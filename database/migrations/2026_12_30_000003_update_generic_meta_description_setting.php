<?php

use App\Support\StorefrontCache;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const NEW_DESCRIPTION = 'Shop NutriBuddy kids wellness gummies, daily nutrition blends, and pediatrician-backed personalized diet charts made with natural Ayurvedic ingredients in India.';

    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $row = DB::table('settings')->where('key', 'meta_description')->first();
        if ($row && stripos(trim((string) $row->value), 'Your Health Partner') === 0) {
            DB::table('settings')->where('key', 'meta_description')->update([
                'value' => self::NEW_DESCRIPTION,
                'updated_at' => now(),
            ]);
            StorefrontCache::forgetSettings();
        }

        $pageSeoRow = DB::table('settings')->where('key', 'page_seo')->first();
        if ($pageSeoRow && is_string($pageSeoRow->value)) {
            $decoded = json_decode($pageSeoRow->value, true);
            if (is_array($decoded) && isset($decoded['home']['description']) && stripos(trim((string) $decoded['home']['description']), 'Your Health Partner') === 0) {
                $decoded['home']['description'] = self::NEW_DESCRIPTION;
                DB::table('settings')->where('key', 'page_seo')->update([
                    'value' => json_encode($decoded),
                    'updated_at' => now(),
                ]);
                StorefrontCache::forgetSettings();
            }
        }
    }

    public function down(): void
    {
        // Non-destructive copy update; no rollback required.
    }
};
