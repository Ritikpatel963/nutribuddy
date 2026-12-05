<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Add batch-wise inventory tracking, expiry control, and order-item manual batch allocation tables.
 *
 * Reason:
 * - Track Batch No., Mfg Date, Expiry Date, and Manufacturer Name per product/variant for safety and recall traceability.
 * - Exclude expired batches from sellable stock automatically while allowing manual batch selection during Admin order processing.
 * - Support combo product expansion into per-component batch allocations and explicit return restocking control.
 *
 * Affected tables:
 * - `inventory_batches` (new table)
 * - `order_item_batch_allocations` (new table)
 * - `inventories` (`is_batch_tracked` flag)
 * - `order_returns` (`restock_to_batch`, `restocked_at`)
 *
 * Data impact:
 * - Purely additive schema changes; existing flat-stock products continue functioning cleanly (`is_batch_tracked = false`).
 *
 * Rollback limits & manual production steps:
 * - Rolling back drops `order_item_batch_allocations` and `inventory_batches` along with batch provenance history.
 * - Run `php artisan migrate` manually during deployment per `.ai/DATABASE_RULES.md`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')
                ->constrained('products')
                ->onDelete('cascade');
            $table->foreignId('product_variant_id')
                ->nullable()
                ->constrained('product_variants')
                ->onDelete('cascade');
            $table->string('batch_no', 100)->index();
            $table->date('mfg_date');
            $table->date('expiry_date')->index();
            $table->string('manufacturer_name', 191);
            $table->unsignedInteger('qty_received')->default(0);
            $table->unsignedInteger('qty_available')->default(0);
            $table->unsignedInteger('qty_allocated')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamps();

            $table->index(['product_variant_id', 'is_active', 'expiry_date'], 'ib_variant_active_expiry_idx');
            $table->index(['product_id', 'is_active', 'expiry_date'], 'ib_product_active_expiry_idx');
            $table->unique(['product_id', 'product_variant_id', 'batch_no'], 'ib_prod_var_batch_unique');
        });

        Schema::create('order_item_batch_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')
                ->constrained('orders')
                ->onDelete('cascade');
            $table->foreignId('order_item_id')
                ->constrained('order_items')
                ->onDelete('cascade');
            $table->foreignId('component_product_id')
                ->nullable()
                ->constrained('products')
                ->nullOnDelete();
            $table->foreignId('component_variant_id')
                ->nullable()
                ->constrained('product_variants')
                ->nullOnDelete();
            $table->foreignId('inventory_batch_id')
                ->constrained('inventory_batches')
                ->restrictOnDelete();
            $table->unsignedInteger('quantity');
            // Immutable audit snapshot at allocation time for recall/issue investigations
            $table->string('batch_no', 100)->index();
            $table->date('mfg_date');
            $table->date('expiry_date');
            $table->string('manufacturer_name', 191);
            $table->foreignId('allocated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->dateTime('allocated_at');
            $table->dateTime('released_at')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'released_at'], 'oiba_order_released_idx');
            $table->index(['order_item_id', 'component_variant_id', 'released_at'], 'oiba_item_comp_rel_idx');
        });

        Schema::table('inventories', function (Blueprint $table) {
            $table->boolean('is_batch_tracked')->default(false)->after('track_stock');
            $table->unsignedInteger('unallocated_batch_qty')->default(0)->after('reserved_qty');
        });

        Schema::table('order_returns', function (Blueprint $table) {
            $table->boolean('restock_to_batch')->default(false)->after('refund_amount');
            $table->dateTime('restocked_at')->nullable()->after('restock_to_batch');
        });
    }

    public function down(): void
    {
        Schema::table('order_returns', function (Blueprint $table) {
            $table->dropColumn(['restock_to_batch', 'restocked_at']);
        });

        Schema::table('inventories', function (Blueprint $table) {
            $table->dropColumn(['is_batch_tracked', 'unallocated_batch_qty']);
        });

        Schema::dropIfExists('order_item_batch_allocations');
        Schema::dropIfExists('inventory_batches');
    }
};
