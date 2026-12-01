<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductSubscription;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\PricingService;
use App\Services\ProductSubscriptionFulfillmentService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProductSubscriptionLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_product_creation_pre_registers_and_stores_cashfree_plan_id_and_bumps_version_on_price_change(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::findOrCreate('manage products', 'admin');
        $role = Role::findOrCreate('Catalog Manager', 'admin');
        $role->givePermissionTo('manage products');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        $category = Category::factory()->create(['is_active' => true]);
        $taxRate = TaxRate::factory()->create(['rate' => 18, 'code' => 'GST18']);

        config([
            'services.cashfree.subscription_app_id' => 'cf-sub-app',
            'services.cashfree.subscription_secret_key' => 'cf-sub-secret',
            'services.cashfree.env' => 'sandbox',
        ]);

        Http::fake([
            'https://sandbox.cashfree.com/pg/plans/*' => Http::response(['message' => 'Not found'], 404),
            'https://sandbox.cashfree.com/pg/plans' => Http::response([
                'plan_id' => 'SYNCED',
                'plan_status' => 'ACTIVE',
            ], 200),
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.products.store'), [
                'name' => 'Gummy Daily',
                'product_type' => 'simple',
                'category_id' => $category->id,
                'tax_rate_id' => $taxRate->id,
                'base_price' => 649,
                'sku' => 'SUB-PLAN-GUMMY',
                'stock_qty' => 25,
                'track_stock' => 1,
                'is_active' => 1,
                'has_custom_subscriptions' => 1,
                'subscription_plans' => [
                    [
                        'duration_months' => 3,
                        'month_1_price' => 649,
                        'recurring_price' => 549,
                        'badge_text' => 'Popular',
                        'is_active' => 1,
                    ],
                ],
            ])
            ->assertRedirect();

        $plan = ProductSubscriptionPlan::query()->firstOrFail();
        $this->assertNotNull($plan->cashfree_plan_id);
        $this->assertStringEndsWith('_M3_V1', $plan->cashfree_plan_id);
        $this->assertNotNull($plan->cashfree_plan_synced_at);

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://sandbox.cashfree.com/pg/plans'
            && $request['plan_id'] === $plan->cashfree_plan_id
            && $request['plan_interval_type'] === 'MONTH'
            && $request['plan_intervals'] === 1
            && $request['plan_max_cycles'] === 3
            && (float) $request['plan_recurring_amount'] === round(549 * 1.18, 2));

        // Updating price bumps version V1 -> V2 and registers a new Cashfree plan ID without overwriting V1.
        $product = $plan->product;
        $this->actingAs($admin, 'admin')
            ->put(route('admin.ecommerce.products.update', $product), [
                'name' => 'Gummy Daily',
                'product_type' => 'simple',
                'category_id' => $category->id,
                'tax_rate_id' => $taxRate->id,
                'base_price' => 649,
                'sku' => 'SUB-PLAN-GUMMY',
                'stock_qty' => 25,
                'track_stock' => 1,
                'is_active' => 1,
                'has_custom_subscriptions' => 1,
                'subscription_plans' => [
                    [
                        'id' => $plan->id,
                        'duration_months' => 3,
                        'month_1_price' => 649,
                        'recurring_price' => 519,
                        'badge_text' => 'Popular',
                        'is_active' => 1,
                    ],
                ],
            ])
            ->assertRedirect();

        $plan->refresh();
        $this->assertSame(2, $plan->cashfree_plan_version);
        $this->assertStringEndsWith('_M3_V2', $plan->cashfree_plan_id);
    }

    public function test_subscription_gst_and_fulfillment_compute_indian_gst_when_tax_rate_exists_and_inclusive_when_unset(): void
    {
        Setting::set('store_state', 'Gujarat');
        $pricing = app(PricingService::class);

        $category = Category::factory()->create();
        $gst18 = TaxRate::factory()->create(['rate' => 18, 'code' => 'GST18']);

        $taxableProduct = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $gst18->id,
            'hsn_code' => '21069099',
        ]);
        $inclusiveProduct = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => null,
            'hsn_code' => '21069099',
        ]);

        // Intra-state (Gujarat -> Gujarat): 9% CGST + 9% SGST on top at checkout
        $intraCheckout = $pricing->calculateSubscriptionCharge($taxableProduct, 500.00, 'Gujarat', false);
        $this->assertSame(500.00, $intraCheckout['subtotal']);
        $this->assertSame(90.00, $intraCheckout['tax_amount']);
        $this->assertSame(45.00, $intraCheckout['cgst_total']);
        $this->assertSame(45.00, $intraCheckout['sgst_total']);
        $this->assertSame(0.0, $intraCheckout['igst_total']);
        $this->assertSame(590.00, $intraCheckout['grand_total']);

        // Inter-state (Gujarat -> Maharashtra): 18% IGST
        $interCheckout = $pricing->calculateSubscriptionCharge($taxableProduct, 500.00, 'Maharashtra', false);
        $this->assertSame(90.00, $interCheckout['igst_total']);
        $this->assertSame(0.0, $interCheckout['cgst_total']);

        // No TaxRate configured: inclusive of GST (0 extra tax)
        $noTaxCheckout = $pricing->calculateSubscriptionCharge($inclusiveProduct, 649.00, 'Maharashtra', false);
        $this->assertSame(649.00, $noTaxCheckout['subtotal']);
        $this->assertSame(0.0, $noTaxCheckout['tax_amount']);
        $this->assertSame(649.00, $noTaxCheckout['grand_total']);

        // Full cycle fulfillment creates Order, OrderItem, Payment with backed-out GST invoice fields
        $user = User::factory()->create();
        $variant = ProductVariant::create([
            'product_id' => $taxableProduct->id,
            'name' => '30 Pack',
            'sku' => 'SUB-TAX-30',
            'price' => 500.00,
            'is_active' => true,
            'is_default' => true,
        ]);
        Inventory::create([
            'product_id' => $taxableProduct->id,
            'product_variant_id' => $variant->id,
            'stock_qty' => 10,
            'track_stock' => true,
            'is_in_stock' => true,
        ]);
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $taxableProduct->id,
            'duration_months' => 3,
            'month_1_price' => 500.00,
            'recurring_price' => 450.00,
            'is_active' => true,
        ]);
        $sub = ProductSubscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'product_id' => $taxableProduct->id,
            'variant_id' => $variant->id,
            'shipping_address' => [
                'name' => $user->name,
                'phone' => '9876543210',
                'address_line_1' => '10 Ring Rd',
                'city' => 'Mumbai',
                'state' => 'Maharashtra',
                'postal_code' => '400001',
                'country' => 'India',
            ],
            'cf_sub_reference' => 'PSUB_TAX_1',
            'cashfree_subscription_id' => 'PSUB_TAX_1',
            'status' => 'PENDING',
            'cycles_completed' => 0,
            'max_cycles' => 3,
            'month_1_price' => 500.00,
            'recurring_price' => 450.00,
        ]);

        $order = app(ProductSubscriptionFulfillmentService::class)
            ->fulfillCycle($sub, 1, 590.00, 'CF_PAY_GST_1');

        $this->assertNotNull($order);
        $this->assertSame(1, $order->subscription_cycle);
        $this->assertSame(500.00, (float) $order->subtotal);
        $this->assertSame(90.00, (float) $order->tax_total);
        $this->assertSame(90.00, (float) $order->igst_total);
        $this->assertSame(0.0, (float) $order->cgst_total);
        $this->assertSame(590.00, (float) $order->grand_total);
        $this->assertNotNull($order->invoice_number);

        $item = $order->items()->firstOrFail();
        $this->assertSame(500.00, (float) $item->unit_price);
        $this->assertSame(90.00, (float) $item->tax_amount);
        $this->assertSame(18.0, (float) $item->tax_percent);
        $this->assertSame('21069099', $item->item_snapshot['hsn_code'] ?? null);

        $payment = Payment::where('order_id', $order->id)->firstOrFail();
        $this->assertSame('cashfree_subscription', $payment->provider);
        $this->assertSame('success', $payment->status);
        $this->assertSame('CF_PAY_GST_1', $payment->gateway_payment_id);
        $this->assertSame(590.00, (float) $payment->amount);
    }
}
