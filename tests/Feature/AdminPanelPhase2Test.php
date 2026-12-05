<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Admin\AdminNavigationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AdminPanelPhase2Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();

        foreach ([
            'view dashboard', 'manage dashboard',
            'view analytics', 'manage analytics',
            'view orders', 'manage orders',
            'view products', 'manage products',
            'view customers', 'manage customers',
            'view promotions', 'manage promotions',
            'view loyalty', 'manage loyalty',
            'view diet chart', 'manage diet chart',
            'view assessment', 'manage assessment',
            'view content', 'manage content',
            'view moderation', 'manage moderation',
            'view administration', 'manage administration',
            'view users', 'manage users',
            'view roles', 'manage roles',
            'view audit log',
        ] as $permission) {
            Permission::findOrCreate($permission, 'admin');
        }
    }

    public function test_all_sidebar_routes_exist_and_super_admin_sees_reorganized_categories(): void
    {
        $role = Role::findOrCreate('Full Admin', 'admin');
        $role->syncPermissions(Permission::where('guard_name', 'admin')->pluck('name')->all());

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        $this->actingAs($admin, 'admin');
        $groups = app(AdminNavigationService::class)->groups();

        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                if (isset($item['route'])) {
                    $this->assertTrue(Route::has($item['route']), "Missing route {$item['route']}");
                }
                foreach ($item['children'] ?? [] as $child) {
                    $this->assertTrue(Route::has($child['route']), "Missing route {$child['route']}");
                }
            }
        }

        $this->get(route('admin.index'))
            ->assertOk()
            ->assertSee('sidebar-menu-group-title')
            ->assertSee('Commerce')
            ->assertSee('Clinical &amp; Content', false)
            ->assertSee('Store &amp; System', false)
            ->assertSee('Orders &amp; Sales', false)
            ->assertSee('Catalog &amp; Inventory', false)
            ->assertSee('Customers &amp; CRM', false)
            ->assertSee('Marketing &amp; Loyalty', false)
            ->assertSee('Store &amp; Finance', false)
            ->assertSee('Variants')
            ->assertSee('Tax Rates &amp; GST', false)
            ->assertSee('nbQuickJumpInput');
    }

    public function test_sidebar_and_quick_jump_strictly_respect_module_permissions(): void
    {
        $role = Role::findOrCreate('Catalog Editor', 'admin');
        $role->syncPermissions(['view dashboard', 'view products', 'manage products']);

        $staff = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $staff->assignRole($role);

        $this->actingAs($staff, 'admin');
        $quickLabels = collect(app(AdminNavigationService::class)->quickJumpItems())->pluck('label')->all();

        $this->assertContains('Products', $quickLabels);
        $this->assertContains('Variants', $quickLabels);
        $this->assertContains('Tax Rates & GST', $quickLabels);
        $this->assertNotContains('Orders', $quickLabels);
        $this->assertNotContains('Diet Plans', $quickLabels);
        $this->assertNotContains('Payment Gateways', $quickLabels);

        $this->get(route('admin.index'))
            ->assertOk()
            ->assertSee('Catalog &amp; Inventory', false)
            ->assertSee('Store &amp; Finance', false)
            ->assertDontSee('Clinical &amp; Content', false)
            ->assertDontSee('Orders &amp; Sales', false)
            ->assertDontSee('Payment Gateways');
    }

    public function test_active_route_highlighting_keeps_parent_dropdown_open_on_child_and_create_routes(): void
    {
        $role = Role::findOrCreate('Catalog Admin', 'admin');
        $role->syncPermissions(['view products', 'manage products']);

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        $response = $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.products.create'));

        $response->assertOk();
        $html = $response->getContent();

        $this->assertStringContainsString('<li class="dropdown open dropdown-open">', $html);
        $this->assertStringContainsString('<a href="'.route('admin.ecommerce.products.index').'" class="active-page">', $html);

        $variantResponse = $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.variants.index'));

        $variantResponse->assertOk();
        $this->assertStringContainsString(
            '<a href="'.route('admin.ecommerce.variants.index').'" class="active-page">',
            $variantResponse->getContent()
        );
    }
}
