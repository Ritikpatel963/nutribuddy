<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DietSubscription;
use App\Models\Inventory;
use App\Models\InventoryBatch;
use App\Models\ManufacturingBatch;
use App\Models\Product;
use App\Models\ProductSubscription;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AdminPanelPhase1Test extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            'view dashboard',
            'view orders',
            'view products',
            'manage products',
            'view promotions',
            'manage settings',
            'view diet chart',
            'manage diet chart',
        ];

        $role = Role::findOrCreate('Super Admin', 'admin');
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

    public function test_flash_success_renders_only_one_toast_and_no_duplicate_alert_banners(): void
    {
        $routes = [
            route('admin.ecommerce.orders.index'),
            route('admin.ecommerce.coupons.index'),
            route('admin.ecommerce.inventory.index'),
            route('admin.ecommerce.settings.auth'),
            route('admin.ecommerce.side-section.index'),
            route('admin.nutrition.lead-queue.index'),
            route('admin.assessment.questions.index'),
            route('admin.2fa.setup'),
        ];

        foreach ($routes as $url) {
            $response = $this->actingAs($this->admin, 'admin')
                ->withSession(['success' => 'Saved cleanly once'])
                ->get($url);

            $response->assertOk();
            $html = $response->getContent();

            $this->assertSame(
                1,
                substr_count($html, 'id="admin-toast-container"'),
                "Expected single toast container on {$url}"
            );
            $this->assertSame(
                1,
                substr_count($html, 'window.nbAdminToast("Saved cleanly once", \'success\');'),
                "Expected single success toast invocation on {$url}"
            );
            $this->assertStringNotContainsString('alert alert-success', $html, "Unexpected inline success alert on {$url}");
            $this->assertStringNotContainsString('aqt-alert success', $html, "Unexpected inline assessment alert on {$url}");
        }
    }

    public function test_coins_reward_column_and_product_form_fields_are_removed(): void
    {
        $this->assertFalse(Schema::hasColumn('products', 'coins_reward'));

        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.ecommerce.products.create'))
            ->assertOk()
            ->assertDontSee('name="coins_reward"', false)
            ->assertDontSee('NB Coins Reward');

        $this->actingAs($this->admin, 'admin')
            ->get(route('admin.ecommerce.products.edit', $product))
            ->assertOk()
            ->assertDontSee('name="coins_reward"', false)
            ->assertDontSee('NB Coins Reward');
    }

    public function test_dashboard_displays_live_active_subscriptions_and_inventory_alerts(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '30 Pack',
            'sku' => 'SUB-VAR-30',
            'price' => 499,
            'is_active' => true,
        ]);
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 1,
            'month_1_price' => 499,
            'recurring_price' => 449,
            'is_active' => true,
        ]);

        ProductSubscription::create([
            'user_id' => $customer->id,
            'plan_id' => $plan->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'cashfree_subscription_id' => 'CF-SUB-LIVE-1',
            'status' => 'ACTIVE',
            'cycles_completed' => 1,
            'max_cycles' => 6,
            'month_1_price' => 499,
            'recurring_price' => 449,
        ]);
        ProductSubscription::create([
            'user_id' => $customer->id,
            'plan_id' => $plan->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'cashfree_subscription_id' => 'CF-SUB-CANCELLED-2',
            'status' => 'CANCELLED',
            'cycles_completed' => 1,
            'max_cycles' => 6,
            'month_1_price' => 499,
            'recurring_price' => 449,
        ]);

        $dietPlan = SubscriptionPlan::create([
            'name' => 'Kid Care Plan',
            'slug' => 'kid-care-plan',
            'price' => 999,
            'monthly_price' => 999,
            'is_active' => true,
        ]);
        DietSubscription::create([
            'user_id' => $customer->id,
            'subscription_plan_id' => $dietPlan->id,
            'model' => 'Kid Care',
            'status' => 'active',
            'payment_status' => 'paid',
            'amount_paid' => 999,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addDays(29),
        ]);

        Inventory::factory()->create([
            'product_id' => $product->id,
            'product_variant_id' => null,
            'track_stock' => true,
            'stock_qty' => 4,
            'reserved_qty' => 0,
        ]);
        $master = ManufacturingBatch::create([
            'batch_no' => 'NB-EXP-SOON-01',
            'mfg_date' => now()->subMonths(6)->toDateString(),
            'default_expiry_date' => now()->addDays(10)->toDateString(),
            'manufacturer_name' => 'NutriLabs',
            'is_active' => true,
        ]);
        InventoryBatch::create([
            'manufacturing_batch_id' => $master->id,
            'product_id' => $product->id,
            'batch_no' => 'NB-EXP-SOON-01',
            'mfg_date' => now()->subMonths(6)->toDateString(),
            'expiry_date' => now()->addDays(10)->toDateString(),
            'manufacturer_name' => 'NutriLabs',
            'qty_received' => 4,
            'qty_available' => 4,
            'qty_allocated' => 0,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->admin, 'admin')
            ->get(route('admin.index'));

        $response->assertOk()
            ->assertDontSee('Module not connected')
            ->assertSee('1 Product')
            ->assertSee('1 Diet')
            ->assertSee('Batches expiring (&lt;= 30d)', false)
            ->assertSee('Low stock SKUs (&lt;= 10)', false);

        $viewStats = $response->viewData('stats');
        $viewSnapshot = $response->viewData('snapshot');

        $this->assertSame(2, $viewStats['active_subscriptions']);
        $this->assertSame(1, $viewStats['active_product_subscriptions']);
        $this->assertSame(1, $viewStats['active_diet_subscriptions']);
        $this->assertSame(1, $viewSnapshot['expiring_batches']);
        $this->assertSame(1, $viewSnapshot['low_stock_items']);
    }
}
