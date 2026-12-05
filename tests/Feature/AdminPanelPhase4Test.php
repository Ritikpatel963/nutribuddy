<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AdminPanelPhase4Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'view products', 'manage products',
            'view orders', 'manage orders',
            'view customers', 'manage customers',
            'view promotions', 'manage promotions',
            'view content', 'manage content',
            'view moderation', 'manage moderation',
            'view administration',
        ];

        $role = Role::findOrCreate('Phase 4 Admin', 'admin');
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

    public function test_coupons_index_does_not_dump_customers_and_async_search_respects_permissions(): void
    {
        $hiddenCustomer = User::factory()->create([
            'name' => 'SecretDumpCustomerXYZ',
            'email' => 'secretdump@example.com',
            'phone' => '9876543210',
            'role' => 'customer',
        ]);

        $index = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.ecommerce.coupons.index'));

        $index->assertOk()
            ->assertSee('data-search-url="'.route('admin.ecommerce.coupons.customers.search').'"', false)
            ->assertDontSee('SecretDumpCustomerXYZ')
            ->assertDontSee('id="dataTable"', false);

        $search = $this->actingAs($this->admin, 'admin')
            ->getJson(route('admin.ecommerce.coupons.customers.search', ['q' => 'SecretDump']));

        $search->assertOk()
            ->assertJsonFragment([
                'value' => (string) $hiddenCustomer->id,
                'text' => 'SecretDumpCustomerXYZ (9876543210)',
            ]);

        $limitedRole = Role::findOrCreate('Order Only', 'admin');
        $limitedRole->syncPermissions(['view orders']);
        $limitedAdmin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $limitedAdmin->assignRole($limitedRole);

        $this->actingAs($limitedAdmin, 'admin')
            ->getJson(route('admin.ecommerce.coupons.customers.search', ['q' => 'Secret']))
            ->assertForbidden();
    }

    public function test_products_index_paginates_and_filters_by_search(): void
    {
        $category = Category::factory()->create(['is_active' => true]);
        Product::factory()->count(27)->create(['category_id' => $category->id]);
        Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'OmegaBrain Special Drops',
            'sku' => 'OMEGA-SP-01',
        ]);

        $page1 = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.ecommerce.products.index'));

        $page1->assertOk()
            ->assertDontSee('id="dataTable"', false);

        $paginator = $page1->viewData('products');
        $this->assertInstanceOf(LengthAwarePaginator::class, $paginator);
        $this->assertSame(28, $paginator->total());
        $this->assertSame(25, $paginator->perPage());

        $filtered = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.ecommerce.products.index', ['search' => 'OMEGA-SP-01']));

        $filtered->assertOk()
            ->assertSee('OmegaBrain Special Drops');
        $this->assertSame(1, $filtered->viewData('products')->total());
    }

    public function test_admin_index_routes_use_server_pagination_without_client_datatable_conflicts(): void
    {
        $cases = [
            ['route' => 'admin.ecommerce.orders.index', 'var' => 'orders'],
            ['route' => 'admin.ecommerce.combos.index', 'var' => 'combos'],
            ['route' => 'admin.ecommerce.variants.index', 'var' => 'variants'],
            ['route' => 'admin.ecommerce.customers.index', 'var' => 'customers'],
            ['route' => 'admin.ecommerce.order-returns.index', 'var' => 'returns'],
            ['route' => 'admin.ecommerce.coupons.index', 'var' => 'coupons'],
            ['route' => 'admin.ecommerce.contact-leads.index', 'var' => 'leads'],
            ['route' => 'admin.ecommerce.support-tickets.index', 'var' => 'tickets'],
            ['route' => 'admin.ecommerce.newsletter.index', 'var' => 'subscribers'],
            ['route' => 'admin.ecommerce.blog-posts.index', 'var' => 'posts'],
            ['route' => 'admin.ecommerce.reviews.index', 'var' => 'reviews'],
            ['route' => 'admin.ecommerce.video-reviews.index', 'var' => 'reviews'],
        ];

        foreach ($cases as $case) {
            $response = $this->actingAs($this->admin, 'admin')
                ->get(route($case['route']));

            $response->assertOk();
            $this->assertInstanceOf(
                LengthAwarePaginator::class,
                $response->viewData($case['var']),
                "Expected paginated collection for {$case['route']}"
            );
            $this->assertStringNotContainsString(
                'id="dataTable"',
                $response->getContent(),
                "Unexpected client DataTable conflict on {$case['route']}"
            );
        }
    }
}
