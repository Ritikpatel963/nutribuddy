<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Centralizes cache keys and invalidation helpers for storefront and settings data.
 */
final class StorefrontCache
{
    public const SETTING_ALL = 'app.settings.all_v1';

    public const SETTING_INSTANCE = 'settings.all_map';

    public const HOME_PAGE_DATA = 'storefront.home_page_data.v1';

    /** @var array<int, string> */
    public const CATALOG_META_KEYS = [
        'storefront.product_catalog_meta.v1',
        'storefront.product_catalog_meta.v2',
        'storefront.product_catalog_meta.v3',
    ];

    public static function forgetSettings(): void
    {
        if (class_exists(\App\Models\Setting::class)) {
            try {
                $ref = new \ReflectionProperty(\App\Models\Setting::class, 'cachedValues');
                $ref->setAccessible(true);
                $ref->setValue(null, []);
            } catch (\Throwable) {
            }
        }

        if (app()->bound(self::SETTING_INSTANCE)) {
            app()->forgetInstance(self::SETTING_INSTANCE);
        }

        try {
            Cache::forget(self::SETTING_ALL);
        } catch (\Throwable) {
        }
    }

    public static function forgetCatalogMeta(): void
    {
        try {
            foreach (self::CATALOG_META_KEYS as $key) {
                Cache::forget($key);
            }
        } catch (\Throwable) {
        }
    }

    public static function forgetHomePageData(): void
    {
        try {
            Cache::forget(self::HOME_PAGE_DATA);
        } catch (\Throwable) {
        }
    }

    public static function forgetCatalogAndHome(): void
    {
        self::forgetCatalogMeta();
        self::forgetHomePageData();
    }
}
