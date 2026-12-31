<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Support\ImageOptimizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StorefrontSeoAndPerformanceFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_tos_variants_permanently_redirect_to_terms(): void
    {
        $this->get('/TOS')->assertStatus(301)->assertRedirect('/terms');
        $this->get('/tos')->assertStatus(301)->assertRedirect('/terms');
        $this->get('/terms')->assertOk();
    }

    public function test_public_storefront_pages_render_proper_canonical_tags_and_private_pages_omit_them(): void
    {
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'slug' => 'dha-test-gummies',
            'is_active' => true,
        ]);

        foreach (['/', '/about', '/ingredients', '/contact', '/terms', '/privacy', '/return-policy', '/cookies', '/product', '/product/' . $product->slug, '/testimonials', '/blog', '/diet-chart'] as $path) {
            $response = $this->get($path);
            $response->assertOk();
            $expected = url($path === '/' ? '/' : $path);
            $response->assertSee('<link rel="canonical" href="' . $expected . '">', false);
        }

        // Non-canonical / transactional pages must NOT emit canonical tags.
        $this->get('/cart')->assertOk()->assertDontSee('rel="canonical"', false);
        $this->get('/search?q=dha')->assertOk()->assertDontSee('rel="canonical"', false);
    }

    public function test_home_page_has_nutribuddy_meta_description_even_if_setting_is_generic(): void
    {
        Setting::set('meta_description', 'Your Health Partner - Premium Nutrition & Wellness Store');

        $response = $this->get('/');
        $response->assertOk();
        $response->assertDontSee('Your Health Partner - Premium Nutrition', false);
        $response->assertSee('NutriBuddy kids wellness gummies', false);
    }

    public function test_storefront_pages_have_no_empty_img_src_and_lazy_load_recaptcha(): void
    {
        config([
            'services.recaptcha.enabled' => true,
            'services.recaptcha.site_key' => 'test-site-key',
            'services.recaptcha.secret_key' => 'test-secret-key',
        ]);

        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'slug' => 'immunity-test-gummies',
            'is_active' => true,
        ]);

        foreach (['/', '/about', '/ingredients', '/contact', '/product/' . $product->slug] as $path) {
            $response = $this->get($path);
            $response->assertOk();
            $response->assertDontSee('src=""', false);
            $response->assertDontSee("src=''", false);
            // Must NOT eagerly emit Google reCAPTCHA script tag on initial page load.
            $response->assertDontSee('<script src="https://www.google.com/recaptcha/api.js', false);
            $response->assertSee('.grecaptcha-badge', false);
            $response->assertSee('data-guest="true"', false);
            $response->assertSee('"isAuthenticated":false', false);
        }
    }

    public function test_image_optimizer_resizes_and_converts_png_upload_to_webp(): void
    {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            $this->markTestSkipped('GD WebP support unavailable.');
        }

        Storage::fake('public');

        $im = imagecreatetruecolor(1800, 1200);
        $bg = imagecolorallocate($im, 255, 120, 160);
        imagefilledrectangle($im, 0, 0, 1800, 1200, $bg);
        $tmpPng = tempnam(sys_get_temp_dir(), 'nb_test_png_');
        imagepng($im, $tmpPng);
        imagedestroy($im);

        $upload = new UploadedFile($tmpPng, 'big-banner.png', 'image/png', null, true);
        $storedPath = ImageOptimizer::storeOptimized($upload, 'products', 'public', 1200, 80);

        $this->assertStringEndsWith('.webp', $storedPath);
        Storage::disk('public')->assertExists($storedPath);

        $info = getimagesizefromstring(Storage::disk('public')->get($storedPath));
        $this->assertIsArray($info);
        $this->assertSame(1200, $info[0]);
        $this->assertSame(800, $info[1]);

        @unlink($tmpPng);
    }
}
