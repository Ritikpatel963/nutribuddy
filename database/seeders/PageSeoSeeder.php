<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Support\PageSeoSettings;
use Illuminate\Database\Seeder;

class PageSeoSeeder extends Seeder
{
    /** @var array<int, string> */
    private const DEMO_PLACEHOLDERS = [
        'this is a about us',
        'this is a demo about us',
        'about-us,nutribuudy,creascita',
    ];

    /**
     * Populate production-ready SEO metadata for every public page in `settings.page_seo`
     * without overwriting real admin customizations.
     */
    public function run(): void
    {
        $existing = Setting::getJson('page_seo', []);
        $defaults = self::defaults();
        $merged = is_array($existing) ? $existing : [];

        foreach (array_keys(PageSeoSettings::pages()) as $routeName) {
            if (! isset($defaults[$routeName])) {
                continue;
            }

            $current = is_array($merged[$routeName] ?? null) ? $merged[$routeName] : [];
            $next = [];

            foreach (['title', 'description', 'keywords', 'og_title', 'og_description', 'og_image_url'] as $field) {
                $existingValue = isset($current[$field]) ? trim((string) $current[$field]) : '';
                $isPlaceholder = $existingValue !== '' && in_array(strtolower($existingValue), self::DEMO_PLACEHOLDERS, true);

                if ($existingValue !== '' && ! $isPlaceholder) {
                    $next[$field] = $existingValue;
                } else {
                    $next[$field] = $defaults[$routeName][$field] ?? null;
                }
            }

            $merged[$routeName] = $next;
        }

        Setting::set('page_seo', json_encode($merged, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), 'seo');
    }

    /** @return array<string, array<string, ?string>> */
    public static function defaults(): array
    {
        return [
            'home' => [
                'title' => "NutriBuddy – India's #1 Kids Ayurvedic & Science Wellness Store",
                'description' => 'Shop pediatrician-approved NutriBuddy kids gummies and personalized diet plans crafted with Ayurvedic herbs and modern nutrition for immunity, focus, and growth.',
                'keywords' => 'NutriBuddy, kids nutrition gummies, pediatric wellness India, child immunity gummies, personalized kids diet chart',
                'og_title' => "NutriBuddy – India's #1 Kids Wellness & Nutrition Store",
                'og_description' => 'Clean Ayurvedic + modern science nutrition gummies and customized kids diet charts trusted by Indian parents.',
                'og_image_url' => null,
            ],
            'about' => [
                'title' => 'About Us — NutriBuddy Kids',
                'description' => 'Discover the story behind NutriBuddy: bridging clean Ayurvedic wisdom and modern pediatric science to help Indian children grow stronger, smarter, and healthier.',
                'keywords' => 'about NutriBuddy, kids wellness brand India, Trivana Lifescience, pediatric nutrition philosophy',
                'og_title' => 'About NutriBuddy — Pediatric Nutrition & Clean Kids Wellness',
                'og_description' => 'Built by parents, pediatricians, and Ayurvedic experts to make daily child nutrition delicious, clean, and effective.',
                'og_image_url' => null,
            ],
            'ingredients' => [
                'title' => 'Clean & Clinically Studied Ingredients | NutriBuddy',
                'description' => 'Explore every ingredient inside NutriBuddy gummies — Algal DHA, Shankhapushpi, Vitamin D3, Zinc, and real fruit extracts with zero artificial dyes or gelatine.',
                'keywords' => 'NutriBuddy ingredients, Algal DHA kids, Shankhapushpi gummies, clean label kids vitamins, vegetarian gummies',
                'og_title' => 'What Goes Into NutriBuddy — Transparent Clean-Label Ingredients',
                'og_description' => '100% vegetarian, pediatrician-formulated blends combining Ayurvedic botanicals with essential vitamins and minerals.',
                'og_image_url' => null,
            ],
            'broadcast' => [
                'title' => 'Parenting & Child Nutrition Podcast | NutriBuddy',
                'description' => 'Watch NutriBuddy Podcast episodes and bite-sized nutritionist shorts featuring pediatricians and child wellness experts on immunity, gut health, focus, and growth.',
                'keywords' => 'NutriBuddy podcast, pediatric nutrition videos, Indian parenting talks, picky eating advice',
                'og_title' => 'The NutriBuddy Podcast — Pediatric & Ayurvedic Parenting Talks',
                'og_description' => 'Practical, science-backed guidance on child nutrition, sleep routines, and immunity from doctors and nutritionists.',
                'og_image_url' => null,
            ],
            'diet_chart' => [
                'title' => 'Personalized Kids Diet Chart & Nutritionist Plan | NutriBuddy',
                'description' => 'Get a custom monthly kids diet chart created by certified pediatric nutritionists tailored to your child’s age, picky eating habits, allergies, and growth goals.',
                'keywords' => 'personalized kids diet chart, child nutritionist plan India, monthly meal planner for kids, NutriBuddy diet plan',
                'og_title' => 'Personalized Monthly Diet Charts for Growing Kids | NutriBuddy',
                'og_description' => 'Indian home-food meal plans customized for your child’s age, deficiencies, food preferences, and growth milestones.',
                'og_image_url' => null,
            ],
            'testimonials' => [
                'title' => 'Parent Reviews & Real Stories | NutriBuddy',
                'description' => 'Read verified reviews and watch video stories from thousands of Indian parents using NutriBuddy gummies and personalized diet plans for their children.',
                'keywords' => 'NutriBuddy reviews, parent testimonials, kids gummy feedback, child nutrition reviews India',
                'og_title' => 'Trusted by 25,000+ Parents Across India | NutriBuddy Reviews',
                'og_description' => 'See real stories and verified feedback from families building healthier daily habits with NutriBuddy.',
                'og_image_url' => null,
            ],
            'contact' => [
                'title' => 'Contact Us — Customer Care & Partnerships | NutriBuddy',
                'description' => 'Reach the NutriBuddy wellness team for support with your orders, product subscriptions, personalized diet charts, or wholesale partnerships.',
                'keywords' => 'contact NutriBuddy, customer support, order help, kids nutrition support India',
                'og_title' => 'Get in Touch with NutriBuddy Customer Care',
                'og_description' => 'Have a question about an order, product, or your child’s nutrition plan? Our team responds within 24 hours.',
                'og_image_url' => null,
            ],
            'return-policy' => [
                'title' => 'Returns, Refunds & Cancellation Policy | NutriBuddy Kids',
                'description' => 'Read NutriBuddy’s clear eligibility criteria, return window, damaged-item replacement process, and refund timeline.',
                'keywords' => 'NutriBuddy return policy, refund policy India, order cancellation terms',
                'og_title' => 'Returns & Refunds Policy — NutriBuddy Kids',
                'og_description' => 'Transparent return eligibility, replacement steps, and full refund timelines for NutriBuddy orders.',
                'og_image_url' => null,
            ],
            'privacy' => [
                'title' => 'Privacy Policy | NutriBuddy Kids',
                'description' => 'Learn how NutriBuddy protects parent contact details, child health assessment records, and payment security transparently.',
                'keywords' => 'NutriBuddy privacy policy, child wellness data protection, Trivana Lifescience',
                'og_title' => 'Privacy Policy — NutriBuddy Kids',
                'og_description' => 'How NutriBuddy handles, secures, and respects your family’s personal and nutrition information.',
                'og_image_url' => null,
            ],
            'terms' => [
                'title' => 'Terms of Service | NutriBuddy Kids',
                'description' => 'Review the Terms of Service governing website usage, e-commerce orders, AutoPay subscriptions, and diet chart programs on NutriBuddy.',
                'keywords' => 'NutriBuddy terms of service, website terms and conditions India, Trivana Lifescience LLP',
                'og_title' => 'Terms of Service — NutriBuddy Kids',
                'og_description' => 'Terms and conditions for purchasing products and wellness subscriptions from NutriBuddy.',
                'og_image_url' => null,
            ],
            'cookies' => [
                'title' => 'Cookie Policy | NutriBuddy Kids',
                'description' => 'Understand how NutriBuddy uses essential and analytics cookies to keep your cart, preferences, and shopping experience reliable.',
                'keywords' => 'NutriBuddy cookie policy, essential cookies, site preferences',
                'og_title' => 'Cookie Policy — NutriBuddy Kids',
                'og_description' => 'Information on how cookies help power your NutriBuddy cart and browsing experience.',
                'og_image_url' => null,
            ],
            'search' => [
                'title' => 'Search NutriBuddy — Products, Ingredients & Parenting Tips',
                'description' => 'Search across NutriBuddy kids gummies, value combo packs, clean ingredients, podcasts, and pediatric nutrition articles.',
                'keywords' => 'search NutriBuddy, kids gummies search, pediatric nutrition articles',
                'og_title' => 'Search NutriBuddy',
                'og_description' => 'Find kids nutrition gummies, ingredients, and expert advice across NutriBuddy.',
                'og_image_url' => null,
            ],
            'cart.page' => [
                'title' => 'Your Shopping Cart | NutriBuddy Kids',
                'description' => 'Review your NutriBuddy cart items, quantities, and exclusive family wellness offers before checkout.',
                'keywords' => 'NutriBuddy shopping cart, kids gummies checkout',
                'og_title' => 'Your Shopping Cart | NutriBuddy Kids',
                'og_description' => 'Complete your NutriBuddy wellness order safely with UPI, cards, or Cash on Delivery.',
                'og_image_url' => null,
            ],
        ];
    }
}
