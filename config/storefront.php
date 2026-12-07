<?php

return [
    'currency_symbol' => env('STOREFRONT_CURRENCY_SYMBOL', '₹'),
    'currency_code' => env('STOREFRONT_CURRENCY_CODE', 'INR'),
    'currency_locale' => env('STOREFRONT_CURRENCY_LOCALE', 'en-IN'),

    'default_product_image' => env('STOREFRONT_DEFAULT_PRODUCT_IMAGE', 'img/product2.png'),
    'default_admin_thumbnail' => env('STOREFRONT_DEFAULT_ADMIN_THUMBNAIL', 'assets/images/logo-icon.png'),

    'related_products_limit' => (int) env('STOREFRONT_RELATED_PRODUCTS_LIMIT', 8),
    'max_cart_qty' => (int) env('STOREFRONT_MAX_CART_QTY', 99),
    'reviews_summary_sample_limit' => (int) env('STOREFRONT_REVIEWS_SUMMARY_LIMIT', 20),
    'reviews_per_page' => (int) env('STOREFRONT_REVIEWS_PER_PAGE', 5),
    'review_thumb_limit' => (int) env('STOREFRONT_REVIEW_THUMB_LIMIT', 3),
    'family_combo_image_limit' => (int) env('STOREFRONT_FAMILY_COMBO_IMAGE_LIMIT', 3),

    'shipping' => [
        'free_shipping_threshold' => (float) env('STOREFRONT_FREE_SHIPPING_THRESHOLD', 500),
        'cod_available' => filter_var(env('STOREFRONT_COD_AVAILABLE', true), FILTER_VALIDATE_BOOLEAN),
        'delivery_min_days' => (int) env('STOREFRONT_DELIVERY_MIN_DAYS', 2),
        'delivery_max_days' => (int) env('STOREFRONT_DELIVERY_MAX_DAYS', 4),
    ],

    'offers' => [
        'bulk_tier_1_qty' => (int) env('STOREFRONT_BULK_TIER_1_QTY', 2),
        'bulk_tier_1_percent' => (int) env('STOREFRONT_BULK_TIER_1_PERCENT', 5),
        'bulk_tier_2_qty' => (int) env('STOREFRONT_BULK_TIER_2_QTY', 3),
        'bulk_tier_2_percent' => (int) env('STOREFRONT_BULK_TIER_2_PERCENT', 10),
    ],

    'loyalty' => [
        'coin_name' => env('STOREFRONT_COIN_NAME', 'NB Coins'),
    ],

    'defaults' => [
        'age_group' => env('STOREFRONT_DEFAULT_AGE_GROUP', '4+'),
    ],

    'pincode' => [
        'pattern' => '/^\d{6}$/',
    ],
];
