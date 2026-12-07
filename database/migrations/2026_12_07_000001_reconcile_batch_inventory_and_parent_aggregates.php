<?php

use App\Services\InventoryBatchService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Reconcile batch SKU bindings, combo self-stock flags, and parent inventory aggregates.
 *
 * Reason:
 * - Legacy simple-product batches with `product_variant_id = NULL` could remain split from the product's
 *   default active variant SKU row.
 * - Virtual combo products (`is_combo = true`) previously had self `track_stock = true, stock_qty = 0` rows
 *   that caused storefront combo cards to display Out of Stock even when child items had active batches.
 * - Parent (`product_variant_id = NULL`) aggregate inventory rows previously stayed at `0` because
 *   `recalculateParentAggregate()` skipped rows flagged with `is_batch_tracked = true`.
 *
 * Affected tables:
 * - `inventory_batches` (`product_variant_id` backfill when safe against `ib_prod_var_batch_unique`)
 * - `order_item_batch_allocations` (`component_variant_id` alignment for reassigned batch rows)
 * - `inventories` (`track_stock`, `stock_qty`, `is_in_stock`, `is_batch_tracked`)
 *
 * Data impact:
 * - Non-destructive normalization and recomputation from live `inventory_batches`.
 *
 * Rollback limits & manual production steps:
 * - Recomputing materialized aggregate counts cannot restore prior out-of-sync `0` rows; `down()` is intentionally a no-op.
 * - Run `php artisan migrate` manually during deployment per `.ai/DATABASE_RULES.md`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inventories') || ! Schema::hasTable('inventory_batches')) {
            return;
        }

        // 1. Align null-variant batch lines to the product's default active variant when unambiguous.
        $nullVariantBatches = DB::table('inventory_batches')
            ->whereNull('product_variant_id')
            ->orderBy('id')
            ->get(['id', 'product_id', 'batch_no']);

        foreach ($nullVariantBatches as $batchRow) {
            $defaultVariantId = DB::table('product_variants')
                ->where('product_id', $batchRow->product_id)
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->value('id');

            if (! $defaultVariantId) {
                continue;
            }

            $conflict = DB::table('inventory_batches')
                ->where('product_id', $batchRow->product_id)
                ->where('product_variant_id', $defaultVariantId)
                ->where('batch_no', $batchRow->batch_no)
                ->where('id', '!=', $batchRow->id)
                ->exists();

            if ($conflict) {
                continue;
            }

            DB::table('inventory_batches')
                ->where('id', $batchRow->id)
                ->update([
                    'product_variant_id' => $defaultVariantId,
                    'updated_at' => now(),
                ]);

            if (Schema::hasTable('order_item_batch_allocations')) {
                DB::table('order_item_batch_allocations')
                    ->where('inventory_batch_id', $batchRow->id)
                    ->whereNull('component_variant_id')
                    ->update([
                        'component_variant_id' => $defaultVariantId,
                        'updated_at' => now(),
                    ]);
            }
        }

        // 2. Virtual combo packs derive availability strictly from child components, never self-stock.
        $comboProductIds = DB::table('products')->where('is_combo', true)->pluck('id')->all();
        if (! empty($comboProductIds)) {
            DB::table('inventories')
                ->whereIn('product_id', $comboProductIds)
                ->update([
                    'track_stock' => false,
                    'is_batch_tracked' => true,
                    'stock_qty' => 0,
                    'is_in_stock' => true,
                    'updated_at' => now(),
                ]);
        }

        // 3. Synchronize all batch-tracked SKUs and parent product aggregate rows.
        app(InventoryBatchService::class)->recalculateAllActiveBatchedSkus();
    }

    public function down(): void
    {
        // Recomputed materialized inventory counts cannot be safely reverted without losing accuracy.
    }
};
