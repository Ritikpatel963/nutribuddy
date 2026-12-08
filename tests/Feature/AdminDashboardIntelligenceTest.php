<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\DietSubscription;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductSubscription;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\StorefrontTrafficDaily;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Admin\Dashboard\DashboardOverviewService;
use App\Services\InventoryBatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AdminDashboardIntelligenceTest extends TestCase
{
    use RefreshDatabase;

    private function dashboardAdmin(): User
    {
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        $perms = [
            Permission::findOrCreate('view dashboard', 'admin'),
            Permission::findOrCreate('view orders', 'admin'),
            Permission::findOrCreate('view customers', 'admin'),
        ];

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->givePermissionTo($perms);

        return $admin;
    }

    public function test_storefront_traffic_middleware_tracks_unique_daily_sessions_and_skips_admin(): void
    {
        $admin = $this->dashboardAdmin();

        // Real storefront GET counts once per session per day.
        $this->get('/')->assertOk();
        $this->get('/')->assertOk();

        $todayRow = StorefrontTrafficDaily::whereDate('traffic_date', now()->toDateString())->first();
        $this->assertNotNull($todayRow);
        $this->assertSame(1, (int) $todayRow->sessions_count);
        $this->assertSame(2, (int) $todayRow->page_views_count);

        // Admin traffic does not inflate storefront sessions.
        $this->actingAs($admin, 'admin')->get(route('admin.index'))->assertOk();
        $this->assertSame(1, (int) $todayRow->fresh()->sessions_count);
    }

    public function test_dashboard_metrics_attention_queues_and_retention_sections_compute_accurately(): void
    {
        $admin = $this->dashboardAdmin();
        $category = Category::factory()->create(['is_active' => true]);

        // Product with low_stock_threshold = 5, expiry_alert_days = 40, reorder_cycle_days = 25.
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Immunity Gummies',
            'sku' => 'IMG-01',
            'base_price' => 500,
            'low_stock_threshold' => 5,
            'expiry_alert_days' => 40,
            'reorder_cycle_days' => 25,
            'is_active' => true,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '30 Gummies',
            'sku' => 'IMG-01-V1',
            'price' => 500,
            'is_active' => true,
            'is_default' => true,
        ]);
        Inventory::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'track_stock' => true,
            'is_batch_tracked' => true,
            'stock_qty' => 0,
            'low_stock_threshold' => 5,
            'is_in_stock' => false,
        ]);

        // Batch with 4 available units (<= threshold 5 -> Low stock) & expiring in 35 days (<= 40d -> Expiring).
        app(InventoryBatchService::class)->createBatch([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'batch_no' => 'EXP-35-LOT',
            'mfg_date' => now()->subMonth()->toDateString(),
            'expiry_date' => now()->addDays(35)->toDateString(),
            'manufacturer_name' => 'NutriLabs',
            'qty_received' => 4,
        ], $admin->id);

        $repeatCustomer = User::factory()->create(['role' => 'customer', 'name' => 'Repeat Priya']);
        $reorderCustomer = User::factory()->create(['role' => 'customer', 'name' => 'Reorder Rahul']);
        $cartCustomer = User::factory()->create(['role' => 'customer', 'name' => 'Cart Kabir']);

        // 1. Paid awaiting dispatch (Prepaid).
        Order::factory()->create([
            'user_id' => $repeatCustomer->id,
            'order_number' => 'ORD-PREPAID-1',
            'customer_name' => $repeatCustomer->name,
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
            'status' => 'confirmed',
            'grand_total' => 1000,
            'created_at' => now()->subHours(2),
        ]);

        // 2. COD RTO order on same repeat customer (makes Repeat Customer = 1/1 in period or 1/2).
        Order::factory()->create([
            'user_id' => $repeatCustomer->id,
            'order_number' => 'ORD-COD-RTO',
            'customer_name' => $repeatCustomer->name,
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'status' => 'shipped',
            'awb_code' => 'AWB-RTO-1',
            'shiprocket_status' => 'RTO INITIATED',
            'shiprocket_status_at' => now()->subHours(4),
            'grand_total' => 500,
            'created_at' => now()->subHours(4),
        ]);

        // 3. Failed payment order.
        $failedOrder = Order::factory()->create([
            'user_id' => $cartCustomer->id,
            'order_number' => 'ORD-PAY-FAIL',
            'customer_name' => $cartCustomer->name,
            'payment_method' => 'cashfree',
            'payment_status' => 'failed',
            'status' => 'pending',
            'grand_total' => 750,
            'created_at' => now()->subHour(),
        ]);
        Payment::create([
            'order_id' => $failedOrder->id,
            'provider' => 'cashfree',
            'status' => 'failed',
            'currency' => 'INR',
            'amount' => 750,
            'failure_reason' => 'Insufficient funds',
        ]);

        // 4. Delayed shipment (> 72 hours old, still shipped, not delivered/NDR/RTO).
        Order::factory()->create([
            'user_id' => $repeatCustomer->id,
            'order_number' => 'ORD-DELAY-72',
            'customer_name' => $repeatCustomer->name,
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
            'status' => 'shipped',
            'awb_code' => 'AWB-DELAY-72',
            'shiprocket_status' => 'IN TRANSIT',
            'shiprocket_status_at' => now()->subHours(80),
            'grand_total' => 600,
            'created_at' => now()->subHours(80),
        ]);

        // 5. Pending return refund.
        OrderReturn::create([
            'order_id' => $failedOrder->id,
            'return_number' => 'RET-PEND-01',
            'reason' => 'Seal torn',
            'status' => 'pickup_scheduled',
            'refund_amount' => 500,
        ]);

        // 6. Abandoned cart (> 60 minutes old, worth 1000).
        $abandonedCart = Cart::create([
            'user_id' => $cartCustomer->id,
            'currency' => 'INR',
            'updated_at' => now()->subHours(3),
            'created_at' => now()->subHours(3),
        ]);
        CartItem::create([
            'cart_id' => $abandonedCart->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'quantity' => 2,
        ]);
        \DB::table('carts')->where('id', $abandonedCart->id)->update(['updated_at' => now()->subHours(3)]);

        // 7. Customer due to reorder (delivered 32 days ago > 25d reorder_cycle_days, no newer order or subscription).
        $oldDelivered = Order::factory()->create([
            'user_id' => $reorderCustomer->id,
            'order_number' => 'ORD-OLD-REORDER',
            'customer_name' => $reorderCustomer->name,
            'customer_email' => $reorderCustomer->email,
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
            'status' => 'delivered',
            'grand_total' => 500,
            'placed_at' => now()->subDays(32),
            'created_at' => now()->subDays(32),
        ]);
        \DB::table('orders')->where('id', $oldDelivered->id)->update(['created_at' => now()->subDays(32)]);
        OrderItem::factory()->create([
            'order_id' => $oldDelivered->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'product_name' => $product->name,
            'sku' => $variant->sku,
            'quantity' => 1,
            'unit_price' => 500,
            'line_total' => 500,
        ]);

        // 8. Subscription renewal due in 3 days + 1 failed autopay collection.
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 3,
            'month_1_price' => 450,
            'recurring_price' => 420,
            'is_active' => true,
        ]);
        ProductSubscription::create([
            'user_id' => $repeatCustomer->id,
            'plan_id' => $plan->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'cashfree_subscription_id' => 'CF-RENEW-1',
            'status' => 'ACTIVE',
            'cycles_completed' => 1,
            'max_cycles' => 3,
            'month_1_price' => 450,
            'recurring_price' => 420,
            'next_billing_at' => now()->addDays(3),
        ]);
        ProductSubscription::create([
            'user_id' => $cartCustomer->id,
            'plan_id' => $plan->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'cashfree_subscription_id' => 'CF-FAIL-1',
            'status' => 'ON_HOLD',
            'cycles_completed' => 1,
            'max_cycles' => 3,
            'month_1_price' => 450,
            'recurring_price' => 420,
            'last_payment_status' => 'FAILED',
            'last_payment_failure_reason' => 'Mandate debit declined',
        ]);

        $dietPlan = SubscriptionPlan::create([
            'name' => 'Plus Care Plan',
            'slug' => 'plus-care-plan',
            'price' => 999,
            'monthly_price' => 999,
            'is_active' => true,
        ]);
        DietSubscription::create([
            'user_id' => $repeatCustomer->id,
            'subscription_plan_id' => $dietPlan->id,
            'model' => 'Plus Care',
            'status' => 'active',
            'payment_status' => 'paid',
            'amount_paid' => 999,
            'starts_at' => now()->subDays(26),
            'expires_at' => now()->addDays(4),
        ]);

        StorefrontTrafficDaily::recordHit(true);
        StorefrontTrafficDaily::recordHit(true);

        $data = app(DashboardOverviewService::class)->stats();

        $this->assertSame(3, $data['commercial']['prepaid_orders']);
        $this->assertSame(1, $data['commercial']['cod_orders']);
        $this->assertEquals(75.0, $data['commercial']['prepaid_order_pct']);
        $this->assertEquals(50.0, $data['commercial']['rto_rate']); // 1 RTO / 2 dispatched in 7d period
        $this->assertEquals(1000.0, $data['commercial']['abandoned_carts_value']);
        $this->assertSame(1, $data['commercial']['abandoned_carts_count']);
        $this->assertSame(1, $data['commercial']['low_stock_count']);

        $this->assertSame(1, $data['needsAttention']['counts']['paid_awaiting_dispatch']);
        $this->assertSame(1, $data['needsAttention']['counts']['failed_payments']);
        $this->assertSame(1, $data['needsAttention']['counts']['delayed_shipments']);
        $this->assertSame(1, $data['needsAttention']['counts']['delivery_failures']);
        $this->assertSame(1, $data['needsAttention']['counts']['pending_refunds']);
        $this->assertSame(1, $data['needsAttention']['counts']['low_stock']);
        $this->assertSame(1, $data['needsAttention']['counts']['expiring_batches']);

        $this->assertSame(1, $data['retention']['counts']['due_reorder']);
        $this->assertSame(2, $data['retention']['counts']['renewals_due']);
        $this->assertSame(1, $data['retention']['counts']['failed_autopay']);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.index'))
            ->assertOk()
            ->assertSee('Prepaid vs COD Split')
            ->assertSee('RTO Rate')
            ->assertSee('Repeat Customer %')
            ->assertSee('Needs Immediate Attention')
            ->assertSee('Retention &amp; Renewals', false)
            ->assertSee(route('admin.nutrition.diet-subscriptions.index'), false)
            ->assertSee('ORD-PREPAID-1')
            ->assertSee('EXP-35-LOT')
            ->assertSee('Reorder Rahul')
            ->assertSee('Mandate debit declined');
    }
}
