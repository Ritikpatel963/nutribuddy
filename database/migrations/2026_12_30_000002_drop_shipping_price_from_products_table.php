<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Drop unused `shipping_price` column from `products`.
 *
 * Reason:
 * - Per-product shipping is no longer used or editable in Admin; checkout charges ₹0 shipping
 *   and applies COD fees centrally via COD Control (`cod_fee`, `cod_fee_threshold`).
 *
 * Affected tables:
 * - `products` (drops nullable decimal column `shipping_price`, no FKs or indexes).
 *
 * Data impact:
 * - Removes legacy per-product `shipping_price` values. Historical `orders.shipping_total`
 *   values remain completely untouched.
 *
 * Rollback limits & manual production steps:
 * - Down migration restores `shipping_price` as nullable decimal(10, 2); prior values cannot be restored.
 * - Run `php artisan migrate --force` manually during deployment after reviewing `.ai/DATABASE_RULES.md`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products') && Schema::hasColumn('products', 'shipping_price')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('shipping_price');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'shipping_price')) {
            Schema::table('products', function (Blueprint $table) {
                $table->decimal('shipping_price', 10, 2)->nullable()->after('cost_price');
            });
        }
    }
};
