<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AdminPanelPhase3Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'view products',
            'manage products',
            'view diet chart',
            'manage diet chart',
            'view administration',
            'manage administration',
        ];

        $role = Role::findOrCreate('Catalog & System Admin', 'admin');
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'admin');
        }
        $role->syncPermissions($permissions);

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'is_active' => true,
        ]);
        $this->admin->assignRole($role);
    }

    public function test_product_create_and_edit_render_tabbed_layout_without_accordion_clutter(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);

        foreach ([
            route('admin.ecommerce.products.create'),
            route('admin.ecommerce.products.edit', $product),
        ] as $url) {
            $response = $this->actingAs($this->admin, 'admin')->get($url);
            $response->assertOk()
                ->assertSee('id="productFormTabs"', false)
                ->assertSee('id="tab-core"', false)
                ->assertSee('id="tab-media"', false)
                ->assertSee('id="tab-content"', false)
                ->assertSee('id="tab-benefits"', false)
                ->assertSee('id="tab-faqs"', false)
                ->assertSee('id="tab-seo"', false)
                ->assertSee('id="productPageContentSubTabs"', false)
                ->assertSee('id="ingredientPickerList"', false)
                ->assertSee('id="ingredientQuickFilter"', false)
                ->assertSee('id="toggleAllFaqsBtn"', false)
                ->assertSee('id="toggleAllAccordionTabsBtn"', false)
                ->assertDontSee('Compact Section Mode');
        }
    }

    public function test_combo_create_and_edit_render_tabbed_layout_with_bundle_container(): void
    {
        $category = Category::factory()->create();
        $combo = Product::factory()->create([
            'category_id' => $category->id,
            'is_combo' => true,
        ]);

        foreach ([
            route('admin.ecommerce.combos.create'),
            route('admin.ecommerce.combos.edit', $combo),
        ] as $url) {
            $this->actingAs($this->admin, 'admin')
                ->get($url)
                ->assertOk()
                ->assertSee('id="productFormTabs"', false)
                ->assertSee('Core &amp; Bundle', false)
                ->assertSee('id="comboPageContentSubTabs"', false)
                ->assertSee('id="comboItemsWrapper"', false)
                ->assertDontSee('Compact Section Mode');
        }
    }

    public function test_tabbed_product_form_saves_fields_across_multiple_tabs_atomically(): void
    {
        $category = Category::factory()->create(['is_active' => true]);
        $taxRate = TaxRate::factory()->create(['rate' => 18]);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.ecommerce.products.store'), [
                'name' => 'Tabbed Growth Gummies',
                'product_type' => 'simple',
                'category_id' => $category->id,
                'tax_rate_id' => $taxRate->id,
                'base_price' => 599,
                'compare_at_price' => 699,
                'meta_title' => 'Tabbed Growth SEO Title',
                'meta_description' => 'SEO description across tab 5',
                'is_active' => 1,
                'has_custom_subscriptions' => 0,
            ])
            ->assertRedirect(route('admin.ecommerce.products.index'));

        $product = Product::where('name', 'Tabbed Growth Gummies')->firstOrFail();
        $this->assertSame('Tabbed Growth SEO Title', $product->meta_title);
        $this->assertSame('SEO description across tab 5', $product->meta_description);
    }

    public function test_notification_templates_uses_collapsible_guide_and_variants_cleans_dead_html(): void
    {
        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.system.notification-templates.index'))
            ->assertOk()
            ->assertSee('id="notifTemplateGuide"', false)
            ->assertSee('Show Placeholders');

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.ecommerce.variants.index'))
            ->assertOk()
            ->assertDontSee('<!-- <div class="card mb-24">', false);
    }
}
