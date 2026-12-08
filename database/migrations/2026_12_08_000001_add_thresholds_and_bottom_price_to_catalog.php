<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'bottom_price')) {
                $table->decimal('bottom_price', 10, 2)->nullable()->after('cost_price');
            }
            if (! Schema::hasColumn('products', 'low_stock_threshold')) {
                $table->unsignedInteger('low_stock_threshold')->default(5)->after('bottom_price');
            }
            if (! Schema::hasColumn('products', 'expiry_alert_days')) {
                $table->unsignedInteger('expiry_alert_days')->default(30)->after('low_stock_threshold');
            }
            if (! Schema::hasColumn('products', 'reorder_cycle_days')) {
                $table->unsignedInteger('reorder_cycle_days')->nullable()->default(30)->after('expiry_alert_days');
            }
        });

        Schema::table('product_variants', function (Blueprint $table) {
            if (! Schema::hasColumn('product_variants', 'bottom_price')) {
                $table->decimal('bottom_price', 10, 2)->nullable()->after('cost_price');
            }
        });

        // Backfill product.low_stock_threshold from any existing parent/default inventory row.
        $thresholds = DB::table('inventories')
            ->whereNull('product_variant_id')
            ->whereNotNull('product_id')
            ->pluck('low_stock_threshold', 'product_id');

        foreach ($thresholds as $productId => $threshold) {
            DB::table('products')
                ->where('id', $productId)
                ->update(['low_stock_threshold' => max(0, (int) $threshold)]);
        }
    }

    public function down(): void
    {
        Schema::table('product_variants', function (Blueprint $table) {
            if (Schema::hasColumn('product_variants', 'bottom_price')) {
                $table->dropColumn('bottom_price');
            }
        });

        Schema::table('products', function (Blueprint $table) {
            $dropColumns = array_values(array_filter([
                Schema::hasColumn('products', 'reorder_cycle_days') ? 'reorder_cycle_days' : null,
                Schema::hasColumn('products', 'expiry_alert_days') ? 'expiry_alert_days' : null,
                Schema::hasColumn('products', 'low_stock_threshold') ? 'low_stock_threshold' : null,
                Schema::hasColumn('products', 'bottom_price') ? 'bottom_price' : null,
            ]));

            if ($dropColumns !== []) {
                $table->dropColumn($dropColumns);
            }
        });
    }
};
