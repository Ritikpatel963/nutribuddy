<?php

namespace App\Support;

use App\Models\Setting;

/** Defines the public, non-product and non-blog pages managed by the page SEO screen. */
class PageSeoSettings
{
    /** @return array<string, array{label: string, path: string}> */
    public static function pages(): array
    {
        return [
            'home' => ['label' => 'Home', 'path' => '/'],
            'about' => ['label' => 'About Us', 'path' => '/about'],
            'ingredients' => ['label' => 'Ingredients', 'path' => '/ingredients'],
            'broadcast' => ['label' => 'Podcast', 'path' => '/podcast'],
            'diet_chart' => ['label' => 'Diet Chart', 'path' => '/diet-chart'],
            'testimonials' => ['label' => 'Testimonials', 'path' => '/testimonials'],
            'privacy' => ['label' => 'Privacy Policy', 'path' => '/privacy'],
            'cookies' => ['label' => 'Cookie Policy', 'path' => '/cookies'],
            'return-policy' => ['label' => 'Returns & Refunds', 'path' => '/return-policy'],
            'terms' => ['label' => 'Terms of Service', 'path' => '/terms'],
            'contact' => ['label' => 'Contact', 'path' => '/contact'],
            'search' => ['label' => 'Search', 'path' => '/search'],
            'cart.page' => ['label' => 'Cart', 'path' => '/cart'],
        ];
    }

    /** @return array<string, string> */
    public function forRoute(?string $routeName): array
    {
        if (! $routeName || ! array_key_exists($routeName, self::pages())) {
            return [];
        }

        $all = Setting::getJson('page_seo', []);

        $settings = is_array($all[$routeName] ?? null) ? $all[$routeName] : [];

        return array_filter($settings, static fn ($value): bool => filled($value));
    }
}
