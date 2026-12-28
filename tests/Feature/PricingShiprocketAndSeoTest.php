<?php

namespace Tests\Feature;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\PricingService;
use App\Services\Shipping\ShiprocketService;
use App\Services\Storefront\ProductDetailViewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PricingShiprocketAndSeoTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_and_variant_display_prices_match_gst_inclusive_checkout_math_even_when_show_in_checkout_is_false(): void
    {
        $category = Category::factory()->create();
        $taxRate = TaxRate::factory()->create([
            'rate' => 18,
            'code' => 'GST18',
            'is_active' => true,
            'show_in_checkout' => false,
        ]);

        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'base_price' => 599,
            'compare_at_price' => 799,
            'is_active' => true,
            'is_variant_enabled' => true,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '30 Gummies',
            'sku' => 'GUM-30',
            'attributes' => ['Size' => '30 pcs'],
            'price' => 681,
            'compare_at_price' => 899,
            'is_active' => true,
            'is_default' => true,
        ]);

        $product->load(['taxRate', 'variants']);

        $this->assertSame(681.0, $variant->display_price);
        $this->assertSame(899.0, $variant->display_compare_price);
        $this->assertSame(681.0, $product->display_price);
        $this->assertSame(899.0, $product->display_compare_price);

        $pdp = $this->get(route('product.show', $product->slug))->assertOk();
        $pdp->assertSee('₹681')
            ->assertDontSee('₹804')
            ->assertSee('Inclusive of all taxes');

        $shop = $this->get(route('product'))->assertOk();
        $shop->assertSee('681')
            ->assertDontSee('804');

        $serviceData = app(ProductDetailViewService::class)->build($product->fresh());
        $this->assertSame(681.0, (float) $serviceData['variantState']['initialPrice']);
    }

    public function test_shiprocket_create_order_sends_inclusive_selling_price_cod_fee_hsn_phone_and_email_fallback(): void
    {
        Queue::fake();
        Cache::forget('shiprocket_token');

        config()->set('services.shiprocket.email', 'api@example.com');
        config()->set('services.shiprocket.password', 'secret');
        config()->set('services.shiprocket.pickup_location', 'NutriWarehouse');

        Http::fake([
            '*/auth/login' => Http::response(['token' => 'sr_token_1']),
            '*/orders/create/adhoc' => Http::response([
                'order_id' => 987654,
                'shipment_id' => 456789,
            ]),
        ]);

        $user = User::factory()->create(['email' => null, 'phone' => '919876543210']);
        $category = Category::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'hsn_code' => '21069099',
        ]);

        $order = Order::factory()->for($user)->create([
            'order_number' => 'ORD-SR-1001',
            'customer_name' => 'Aarav Patel',
            'customer_email' => null,
            'customer_phone' => '919876543210',
            'billing_same_as_shipping' => false,
            'billing_name' => 'Aarav Billing',
            'billing_phone' => '919811223344',
            'billing_address_line_1' => 'Bill Street 1',
            'billing_city' => 'Ahmedabad',
            'billing_state' => 'Gujarat',
            'billing_postal_code' => '380001',
            'shipping_name' => 'Aarav Shipping',
            'shipping_phone' => '919876543210',
            'shipping_address_line_1' => 'Ship Street 9',
            'shipping_city' => 'Mumbai City',
            'shipping_state' => 'Maharashtra',
            'shipping_postal_code' => '400001',
            'payment_method' => 'cod',
            'subtotal' => 577.12,
            'tax_total' => 103.88,
            'discount_total' => 100.00,
            'coin_discount' => 20.00,
            'shipping_total' => 50.00,
            'grand_total' => 636.00,
            'pricing_snapshot' => ['cod_fee' => 25.00],
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => 'Kids Gummy - Mango',
            'sku' => 'NB-GUM-MGO',
            'quantity' => 1,
            'unit_price' => 577.12,
            'tax_percent' => 18,
            'tax_amount' => 85.58,
            'discount_amount' => 120.00,
            'line_total' => 475.42,
            'item_snapshot' => [
                'gross_line_total' => 561.00,
                'hsn_code' => '21069099',
            ],
        ]);

        app(ShiprocketService::class)->createOrder($order->fresh());

        Http::assertSent(function ($request) {
            if (! str_ends_with($request->url(), '/orders/create/adhoc')) {
                return false;
            }

            $data = $request->data();
            $item = $data['order_items'][0] ?? [];

            return $data['payment_method'] === 'COD'
                && $data['shipping_is_billing'] === false
                && $data['billing_address'] === 'Bill Street 1'
                && $data['shipping_address'] === 'Ship Street 9'
                && $data['billing_phone'] === '9811223344'
                && $data['shipping_phone'] === '9876543210'
                && filter_var($data['billing_email'], FILTER_VALIDATE_EMAIL) !== false
                && (float) $item['selling_price'] === 681.0
                && (float) $item['tax'] === 18.0
                && $item['hsn'] === '21069099'
                && (float) $data['shipping_charges'] === 50.0
                && (float) $data['transaction_charges'] === 25.0
                && (float) $data['total_discount'] === 120.0
                && (float) $data['sub_total'] === 681.0;
        });
    }

    public function test_shiprocket_webhook_route_is_csrf_exempt(): void
    {
        $bootstrapContents = file_get_contents(base_path('bootstrap/app.php'));
        $this->assertStringContainsString("'webhooks/courier-tracking'", (string) $bootstrapContents);

        config()->set('services.shiprocket.webhook_token', 'hook-secret');
        $order = Order::factory()->create(['awb_code' => 'AWB-CSRF-1']);

        $this->postJson(route('courier-tracking.webhook'), [
            'awb' => 'AWB-CSRF-1',
            'current_status' => 'IN TRANSIT',
        ], ['x-api-key' => 'hook-secret'])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertSame('IN TRANSIT', $order->fresh()->shiprocket_status);
    }

    public function test_dynamic_sitemap_robots_and_page_seo_tags_render_properly(): void
    {
        $category = Category::factory()->create();
        $activeProduct = Product::factory()->create([
            'category_id' => $category->id,
            'slug' => 'smart-kids-gummy',
            'is_active' => true,
        ]);
        Product::factory()->create([
            'category_id' => $category->id,
            'slug' => 'hidden-draft-gummy',
            'is_active' => false,
        ]);

        $blogCat = BlogCategory::create(['name' => 'Nutrition', 'slug' => 'nutrition', 'is_active' => true]);
        $publishedPost = BlogPost::create([
            'title' => 'Immunity Guide for Kids',
            'slug' => 'immunity-guide-for-kids',
            'blog_category_id' => $blogCat->id,
            'content' => '<p>Healthy habits</p>',
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);
        BlogPost::create([
            'title' => 'Unpublished Draft',
            'slug' => 'unpublished-draft',
            'blog_category_id' => $blogCat->id,
            'content' => '<p>Draft</p>',
            'status' => 'draft',
            'published_at' => null,
        ]);

        $sitemap = $this->get(route('sitemap'))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        $sitemap->assertSee(route('home'))
            ->assertSee(route('product.show', $activeProduct->slug))
            ->assertSee(route('blog.show', $publishedPost->slug))
            ->assertDontSee('hidden-draft-gummy')
            ->assertDontSee('unpublished-draft');

        $robots = $this->get(route('robots'))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/plain; charset=UTF-8');

        $robots->assertSee('Disallow: /admin')
            ->assertSee('Disallow: /checkout')
            ->assertSee('Sitemap: '.route('sitemap'));

        $this->get(route('about'))
            ->assertOk()
            ->assertSee('<meta property="og:title"', false)
            ->assertSee('<meta property="og:description"', false)
            ->assertSee('<meta name="twitter:card"', false);

        $this->get(route('product.show', $activeProduct->slug))
            ->assertOk()
            ->assertSee('<link rel="canonical" href="'.route('product.show', $activeProduct->slug).'">', false);

        $this->get(route('cart.page'))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }

    public function test_page_seo_seeder_populates_all_public_pages_and_preserves_custom_admin_entries(): void
    {
        \App\Models\Setting::set('page_seo', json_encode([
            'about' => [
                'title' => 'This is a About US',
                'description' => 'this is a demo about us',
                'keywords' => 'about-us,nutribuudy,creascita',
            ],
            'contact' => [
                'title' => 'Custom Contact SEO Title',
                'description' => 'Custom contact description saved by admin.',
                'keywords' => 'custom, contact',
            ],
        ]), 'seo');

        $this->seed(\Database\Seeders\PageSeoSeeder::class);

        $saved = \App\Models\Setting::getJson('page_seo', []);

        foreach (array_keys(\App\Support\PageSeoSettings::pages()) as $routeName) {
            $this->assertArrayHasKey($routeName, $saved);
            $this->assertNotEmpty($saved[$routeName]['title']);
            $this->assertNotEmpty($saved[$routeName]['description']);
        }

        $this->assertSame('About Us — NutriBuddy Kids', $saved['about']['title']);
        $this->assertSame('Custom Contact SEO Title', $saved['contact']['title']);
        $this->assertSame('Custom contact description saved by admin.', $saved['contact']['description']);
    }

    public function test_404_page_renders_with_clean_layout_noindex_and_navigation_links(): void
    {
        $response = $this->get('/non-existent-page-check-404')
            ->assertNotFound();

        $response->assertSee('nb-not-found')
            ->assertSee('Error 404')
            ->assertSee('We couldn’t find that page')
            ->assertSee('Go to Home')
            ->assertSee('Browse Products')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }
}
