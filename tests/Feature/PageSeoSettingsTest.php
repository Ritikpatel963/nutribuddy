<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Support\PageSeoSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class PageSeoSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function adminWithSeoPermission(): User
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->givePermissionTo(Permission::findOrCreate('manage administration', 'admin'));

        return $admin;
    }

    public function test_admin_can_save_seo_metadata_for_a_selected_public_page(): void
    {
        $admin = $this->adminWithSeoPermission();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.settings.page-seo', ['page' => 'about']))
            ->assertOk()
            ->assertSee('About Us')
            ->assertSee('/about');

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.settings.page-seo.update'), [
                'page' => 'about',
                'title' => 'About NutriBuddy Kids',
                'description' => 'Learn about NutriBuddy and our approach to child wellness.',
                'keywords' => 'NutriBuddy, child wellness',
                'robots' => 'index,follow',
                'canonical_url' => 'https://nutribuddy.in/about',
                'og_title' => 'Meet NutriBuddy',
                'og_description' => 'Our child wellness story.',
                'og_image_url' => 'https://nutribuddy.in/images/about-share.jpg',
            ])
            ->assertRedirect(route('admin.ecommerce.settings.page-seo', ['page' => 'about']))
            ->assertSessionHasNoErrors();

        $this->get(route('about'))
            ->assertOk()
            ->assertSee('<title>About NutriBuddy Kids</title>', false)
            ->assertSee('name="description" content="Learn about NutriBuddy and our approach to child wellness."', false)
            ->assertSee('name="keywords" content="NutriBuddy, child wellness"', false)
            ->assertSee('name="robots" content="index,follow"', false)
            ->assertSee('rel="canonical" href="https://nutribuddy.in/about"', false)
            ->assertSee('property="og:title" content="Meet NutriBuddy"', false)
            ->assertSee('property="og:description" content="Our child wellness story."', false)
            ->assertSee('property="og:image" content="https://nutribuddy.in/images/about-share.jpg"', false)
            ->assertSee('name="twitter:card" content="summary_large_image"', false)
            ->assertSee('name="twitter:title" content="Meet NutriBuddy"', false);
    }

    public function test_seo_settings_are_isolated_per_page_and_blank_fields_can_clear_metadata(): void
    {
        $admin = $this->adminWithSeoPermission();
        Setting::set('page_seo', json_encode([
            'about' => ['title' => 'About title', 'robots' => 'noindex,follow'],
            'terms' => ['title' => 'Terms title'],
        ]), 'seo');

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.settings.page-seo.update'), [
                'page' => 'about',
                'title' => '',
                'description' => '',
                'keywords' => '',
                'robots' => '',
                'canonical_url' => '',
                'og_title' => '',
                'og_description' => '',
                'og_image_url' => '',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Terms title', app(PageSeoSettings::class)->forRoute('terms')['title']);
        $this->assertSame([], app(PageSeoSettings::class)->forRoute('about'));
    }

    public function test_product_and_blog_routes_are_not_managed_by_this_editor(): void
    {
        $pages = PageSeoSettings::pages();

        $this->assertArrayNotHasKey('product', $pages);
        $this->assertArrayNotHasKey('product.show', $pages);
        $this->assertArrayNotHasKey('blog', $pages);
        $this->assertArrayNotHasKey('blog.show', $pages);
        $this->assertSame([], app(PageSeoSettings::class)->forRoute('product.show'));
        $this->assertSame([], app(PageSeoSettings::class)->forRoute('blog.show'));
    }

    public function test_admin_cannot_save_seo_for_an_unregistered_route(): void
    {
        $admin = $this->adminWithSeoPermission();

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.settings.page-seo.update'), [
                'page' => 'product.show',
                'title' => 'Should not be editable here',
            ])
            ->assertSessionHasErrors('page');
    }

    public function test_page_seo_routes_require_administration_permissions(): void
    {
        $this->get(route('admin.ecommerce.settings.page-seo'))->assertRedirect();

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.settings.page-seo'))
            ->assertForbidden();
    }
}
