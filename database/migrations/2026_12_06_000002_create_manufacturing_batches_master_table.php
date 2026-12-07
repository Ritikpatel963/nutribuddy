<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Upgrade inventory batches to a two-level Manufacturing Batch Master + Line Items model
 * and enforce Option B strict batch-only stock across existing inventory rows.
 *
 * Reason:
 * - Multiple products/variants can be produced under one Batch No. (same Mfg Date & Manufacturer).
 * - Batch-level quarantine/recall (`manufacturing_batches.is_active`) immediately controls all products in that batch.
 * - Option B removes legacy unbatched flat stock on existing databases so all live inventory comes from real batches.
 *
 * Affected tables:
 * - `manufacturing_batches` (new master table)
 * - `inventory_batches` (`manufacturing_batch_id` FK & index)
 * - `inventories` (resets unbatched rows to `is_batch_tracked = true`, `stock_qty = 0`, `is_in_stock = false`)
 *
 * Data impact:
 * - Backfills any pre-existing `inventory_batches` into `manufacturing_batches` grouped by `batch_no`.
 * - Sets legacy `is_batch_tracked = false` rows in `inventories` to `stock_qty = 0` until opening batches are recorded.
 *
 * Rollback limits & manual production steps:
 * - `down()` removes `manufacturing_batch_id` and drops `manufacturing_batches`; zero-reset on legacy flat stock is one-way.
 * - Run `php artisan migrate` manually during deployment per `.ai/DATABASE_RULES.md`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manufacturing_batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_no', 100)->unique();
            $table->date('mfg_date');
            $table->date('default_expiry_date')->index();
            $table->string('manufacturer_name', 191);
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('inventory_batches', function (Blueprint $table) {
            $table->foreignId('manufacturing_batch_id')
                ->nullable()
                ->after('id')
                ->constrained('manufacturing_batches')
                ->onDelete('cascade');

            $table->index(['manufacturing_batch_id', 'is_active'], 'ib_master_active_idx');
        });

        // Backfill existing inventory_batches into manufacturing_batches master records grouped by batch_no.
        $existingBatches = DB::table('inventory_batches')
            ->whereNull('manufacturing_batch_id')
            ->orderBy('id')
            ->get();

        foreach ($existingBatches->groupBy('batch_no') as $batchNo => $rows) {
            $first = $rows->first();
            $masterId = DB::table('manufacturing_batches')->where('batch_no', $batchNo)->value('id');

            if (! $masterId) {
                $masterId = DB::table('manufacturing_batches')->insertGetId([
                    'batch_no' => $batchNo,
                    'mfg_date' => $first->mfg_date,
                    'default_expiry_date' => $first->expiry_date,
                    'manufacturer_name' => $first->manufacturer_name,
                    'is_active' => $rows->contains(fn ($r) => (bool) $r->is_active),
                    'notes' => $first->notes,
                    'created_by' => $first->created_by,
                    'created_at' => $first->created_at ?? now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('inventory_batches')
                ->whereIn('id', $rows->pluck('id')->all())
                ->update(['manufacturing_batch_id' => $masterId]);
        }

        // Option B: Enforce strict batch-only stock across all existing inventory rows that do not yet have batches.
        DB::table('inventories')
            ->where('is_batch_tracked', false)
            ->update([
                'is_batch_tracked' => true,
                'stock_qty' => 0,
                'unallocated_batch_qty' => 0,
                'is_in_stock' => false,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        Schema::table('inventory_batches', function (Blueprint $table) {
            $table->dropForeign(['manufacturing_batch_id']);
            $table->dropIndex('ib_master_active_idx');
            $table->dropColumn('manufacturing_batch_id');
        });

        Schema::dropIfExists('manufacturing_batches');
    }
};
