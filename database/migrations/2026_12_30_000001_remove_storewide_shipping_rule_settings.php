<?php

use App\Support\StorefrontCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Remove deprecated store-wide order shipping rule settings.
 *
 * Reason:
 * - Store-Wide Order Shipping Rules (free_shipping_threshold, flat_shipping_fee,
 *   free_shipping_threshold_basis) are removed in favor of COD Control (cod_fee, cod_fee_threshold).
 *
 * Affected tables:
 * - `settings` (deletes rows for those 3 keys if present).
 *
 * Data impact:
 * - Removes only the 3 deprecated setting keys; all COD settings and historical orders remain intact.
 *
 * Rollback limits & manual production steps:
 * - Down migration is intentionally a no-op since removed configuration values are not retained.
 * - Run `php artisan migrate --force` manually during deployment after reviewing `.ai/DATABASE_RULES.md`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        DB::table('settings')
            ->whereIn('key', [
                'free_shipping_threshold',
                'flat_shipping_fee',
                'free_shipping_threshold_basis',
            ])
            ->delete();

        StorefrontCache::forgetSettings();
    }

    public function down(): void
    {
        // Deprecated store-wide shipping rule settings are not restored automatically.
    }
};
