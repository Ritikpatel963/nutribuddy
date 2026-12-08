<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\CheckoutIntent;
use App\Models\CoinTransaction;
use App\Models\Coupon;
use App\Models\CustomerAddress;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\ProductSubscription;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\Admin\Dashboard\DashboardOverviewService;
use App\Services\Audit\AuditService;
use App\Services\Ecommerce\OrderWorkflowService;
use App\Services\ProductSubscriptionFulfillmentService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CheckoutRetryAndCancelGovernanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        config([
            'services.razorpay.key_id' => 'rzp_test_123',
            'services.razorpay.key_secret' => 'rzp_secret_123',
            'services.aisensy.enabled' => false,
        ]);
    }

    private function makeCustomerWithCartAndAddress(int $stockQty = 5, float $price = 500.0): array
    {
        $user = User::factory()->create([
            'name' => 'Customer 0001',
            'email' => '9999988888@nutribuddy.com',
            'phone' => '9999988888',
            'coins_balance' => 100,
        ]);

        $category = Category::factory()->create();
        $taxRate = TaxRate::factory()->create(['rate' => 0, 'code' => 'GST0']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'base_price' => $price,
            'shipping_price' => 0,
            'is_active' => true,
        ]);

        $inventory = Inventory::factory()->create([
            'product_id' => $product->id,
            'stock_qty' => $stockQty,
            'reserved_qty' => 0,
            'track_stock' => true,
        ]);

        $cart = Cart::create(['user_id' => $user->id]);
        CartItem::create([
            'cart_id' => $cart->id,
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => $price,
            'line_total' => $price,
        ]);

        $address = CustomerAddress::create([
            'user_id' => $user->id,
            'label' => 'Home',
            'full_name' => 'Aarav Sharma',
            'phone' => '9999988888',
            'email' => 'aarav@example.com',
            'address_line_1' => '12 MG Road',
            'city' => 'Ahmedabad',
            'state' => 'Gujarat',
            'postal_code' => '380001',
            'country' => 'India',
            'is_default' => true,
        ]);

        return [$user, $product, $inventory, $cart, $address];
    }

    public function test_razorpay_checkout_defers_order_preserves_cart_allows_retry_and_finalizes_on_verify(): void
    {
        [$user, $product, $inventory, $cart, $address] = $this->makeCustomerWithCartAndAddress(5, 500.0);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_rzp_defer_1',
                'amount' => 50000,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_rzp_ok_1' => fn () => Http::response([
                'id' => 'pay_rzp_ok_1',
                'order_id' => 'order_rzp_defer_1',
                'amount' => (int) round((float) CheckoutIntent::firstOrFail()->amount * 100),
                'currency' => 'INR',
                'status' => 'captured',
            ], 200),
        ]);

        $this->actingAs($user, 'web');

        $placeResponse = $this->postJson(route('user.checkout.place-order'), [
            'payment_method' => 'razorpay',
            'billing_address_id' => $address->id,
            'shipping_address_id' => $address->id,
        ]);

        $placeResponse->assertOk()
            ->assertJsonPath('payment.razorpay_order_id', 'order_rzp_defer_1');

        $intent = CheckoutIntent::firstOrFail();
        $this->assertSame('initiated', $intent->status);
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(1, $cart->fresh()->items()->count());
        $this->assertSame(5, (int) $inventory->fresh()->stock_qty);
        // Placeholder profile updated from checkout address details
        $this->assertSame('Aarav Sharma', $user->fresh()->name);
        $this->assertSame('aarav@example.com', $user->fresh()->email);

        // Simulate gateway failure -> intent becomes failed with retry option & cart remains intact
        $failResponse = $this->postJson(route('user.checkout.payment-failed'), [
            'intent_uuid' => $intent->uuid,
            'reason' => 'Gateway bank timeout',
        ]);

        $failResponse->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('can_retry', true);

        $this->assertSame('failed', $intent->fresh()->status);
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(1, $cart->fresh()->items()->count());

        // Simulate retry verify on same intent -> finalizes real Order & clears Cart
        $signature = hash_hmac('sha256', 'order_rzp_defer_1|pay_rzp_ok_1', 'rzp_secret_123');
        $verifyResponse = $this->postJson(route('razorpay.verify'), [
            'intent_uuid' => $intent->uuid,
            'razorpay_order_id' => 'order_rzp_defer_1',
            'razorpay_payment_id' => 'pay_rzp_ok_1',
            'razorpay_signature' => $signature,
        ]);

        $verifyResponse->assertOk()->assertJsonPath('success', true);
        $this->assertSame('completed', $intent->fresh()->status);
        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(0, $cart->fresh()->items()->count());
        $this->assertSame(4, (int) $inventory->fresh()->stock_qty);
    }

    public function test_online_checkout_stock_conflict_flagged_when_inventory_exhausted_before_capture(): void
    {
        [$user, $product, $inventory, $cart, $address] = $this->makeCustomerWithCartAndAddress(1, 500.0);

        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_rzp_conflict_1',
                'amount' => 50000,
                'currency' => 'INR',
                'status' => 'created',
            ], 200),
            'https://api.razorpay.com/v1/payments/pay_rzp_conflict_1' => fn () => Http::response([
                'id' => 'pay_rzp_conflict_1',
                'order_id' => 'order_rzp_conflict_1',
                'amount' => (int) round((float) CheckoutIntent::firstOrFail()->amount * 100),
                'currency' => 'INR',
                'status' => 'captured',
            ], 200),
        ]);

        $this->actingAs($user, 'web');

        $placeResponse = $this->postJson(route('user.checkout.place-order'), [
            'payment_method' => 'razorpay',
            'billing_address_id' => $address->id,
            'shipping_address_id' => $address->id,
        ]);
        $placeResponse->assertOk();
        $intent = CheckoutIntent::firstOrFail();

        // Another buyer purchases the last unit before callback returns
        $inventory->update(['stock_qty' => 0]);

        $signature = hash_hmac('sha256', 'order_rzp_conflict_1|pay_rzp_conflict_1', 'rzp_secret_123');
        $verifyResponse = $this->postJson(route('razorpay.verify'), [
            'intent_uuid' => $intent->uuid,
            'razorpay_order_id' => 'order_rzp_conflict_1',
            'razorpay_payment_id' => 'pay_rzp_conflict_1',
            'razorpay_signature' => $signature,
        ]);

        $verifyResponse->assertStatus(409)->assertJsonPath('success', false);
        $this->assertSame('stock_conflict', $intent->fresh()->status);
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_user_order_cancel_requires_reason_restocks_and_reverses_pending_and_redeemed_coins(): void
    {
        [$user, $product, $inventory, $cart, $address] = $this->makeCustomerWithCartAndAddress(5, 500.0);

        $coupon = Coupon::create([
            'code' => 'SAVE50',
            'name' => 'Save 50',
            'discount_type' => 'fixed_cart',
            'discount_value' => 50,
            'usage_count' => 1,
            'is_active' => true,
        ]);

        CoinTransaction::create([
            'user_id' => $user->id,
            'type' => 'earned',
            'status' => 'available',
            'amount' => 100,
            'reversed_amount' => 0,
            'description' => 'Available test coins',
            'expires_at' => now()->addMonths(6),
        ]);

        Setting::set('cod_otp_enabled', '0');

        $this->actingAs($user, 'web');

        $placeResponse = $this->postJson(route('user.checkout.place-order'), [
            'payment_method' => 'cod',
            'billing_address_id' => $address->id,
            'shipping_address_id' => $address->id,
            'use_coins' => 1,
        ]);
        $placeResponse->assertOk()->assertJsonPath('order.payment_method', 'cod');

        $order = Order::firstOrFail();
        $this->assertSame(4, (int) $inventory->fresh()->stock_qty);
        $order->update(['coupon_id' => $coupon->id, 'coupon_code' => 'SAVE50']);
        $coinsUsed = (int) $order->coins_redeemed;
        $this->assertGreaterThan(0, $coinsUsed);
        $balanceAfterOrder = (int) $user->fresh()->coins_balance;
        $this->assertSame(100 - $coinsUsed, $balanceAfterOrder);

        // Award pending earned coins as well to test BOTH pending cancellation & spent refund
        $pendingEarn = CoinTransaction::create([
            'user_id' => $user->id,
            'order_id' => $order->id,
            'type' => 'earned',
            'status' => 'pending',
            'amount' => 25,
            'reversed_amount' => 0,
            'description' => 'Pending coins from order',
        ]);

        // Attempt cancel from rendered UI without reason -> 422 JSON validation error
        $badCancel = $this->patchJson(route('user.orders.cancel', $order), ['cancel_form_rendered' => 1]);
        $badCancel->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->assertNotEquals('cancelled', $order->fresh()->status);

        // Cancel with valid reason
        $okCancel = $this->patchJson(route('user.orders.cancel', $order), [
            'reason' => 'Ordered by mistake',
            'comments' => 'Please cancel immediately',
        ]);
        $okCancel->assertOk()->assertJsonPath('message', 'Order cancelled successfully.');

        $order->refresh();
        $this->assertSame('cancelled', $order->status);
        $this->assertSame('Ordered by mistake', $order->cancellation_reason);
        $this->assertSame('Please cancel immediately', $order->cancellation_note);
        $this->assertSame($user->id, $order->cancelled_by);
        $this->assertNotNull($order->cancelled_at);

        // Inventory restocked and coupon released
        $this->assertSame(5, (int) $inventory->fresh()->stock_qty);
        $this->assertSame(0, (int) $coupon->fresh()->usage_count);

        // Spent coins refunded back to user wallet and pending earn cancelled without "+0" descriptions
        $this->assertSame(100, (int) $user->fresh()->coins_balance);
        $this->assertSame('cancelled', $pendingEarn->fresh()->status);
        $this->assertDatabaseMissing('coin_transactions', ['description' => '+0 Coins cancelled']);

        // Calling workflow cancel again is idempotent (does not double restock or double refund)
        app(OrderWorkflowService::class)->cancelByCustomer($order->fresh(), $user->id, 'Duplicate trigger');
        $this->assertSame(5, (int) $inventory->fresh()->stock_qty);
        $this->assertSame(100, (int) $user->fresh()->coins_balance);
    }

    public function test_out_of_stock_blocks_checkout_admin_confirmation_and_subscription_renewal(): void
    {
        [$user, $product, $inventory, $cart, $address] = $this->makeCustomerWithCartAndAddress(0, 500.0);

        Setting::set('cod_otp_enabled', '0');
        $this->actingAs($user, 'web');
        $checkoutRes = $this->postJson(route('user.checkout.place-order'), [
            'payment_method' => 'cod',
            'billing_address_id' => $address->id,
            'shipping_address_id' => $address->id,
        ]);
        $checkoutRes->assertStatus(422);
        $this->assertDatabaseCount('orders', 0);

        // Admin cannot confirm a legacy pending order if inventory is out of stock
        Permission::findOrCreate('manage orders', 'admin');
        $role = Role::findOrCreate('Super Admin', 'admin');
        $role->givePermissionTo('manage orders');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        $pendingOrder = Order::factory()->create([
            'user_id' => $user->id,
            'status' => 'pending',
            'payment_method' => 'cod',
            'payment_status' => 'pending',
        ]);
        OrderItem::withoutEvents(function () use ($pendingOrder, $product): void {
            OrderItem::factory()->create([
                'order_id' => $pendingOrder->id,
                'product_id' => $product->id,
                'product_name' => $product->name,
                'sku' => $product->sku,
                'quantity' => 1,
                'unit_price' => 500,
                'line_total' => 500,
                'item_snapshot' => ['stock_returned_at' => now()->toIso8601String()],
            ]);
        });

        $this->actingAs($admin, 'admin');
        $confirmRes = $this->patch(route('admin.ecommerce.orders.update-status', $pendingOrder), [
            'status' => 'confirmed',
        ]);
        $confirmRes->assertSessionHasErrors('status');
        $this->assertSame('pending', $pendingOrder->fresh()->status);

        // Subscription fulfillment cannot generate renewal order when stock is 0
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Default Variant',
            'sku' => $product->sku.'-V1',
            'price' => 500,
            'is_default' => true,
            'is_active' => true,
        ]);
        Inventory::factory()->create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'stock_qty' => 0,
            'reserved_qty' => 0,
            'track_stock' => true,
        ]);

        $subPlan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 3,
            'month_1_price' => 500,
            'recurring_price' => 450,
            'is_active' => true,
        ]);

        $sub = ProductSubscription::create([
            'user_id' => $user->id,
            'plan_id' => $subPlan->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'address_id' => $address->id,
            'billing_address_id' => $address->id,
            'shipping_address' => ['state' => 'Gujarat'],
            'billing_address' => ['state' => 'Gujarat'],
            'cashfree_subscription_id' => 'sub_test_oos_1',
            'month_1_price' => 500,
            'recurring_price' => 450,
            'status' => 'active',
            'next_billing_at' => now()->subMinute(),
            'last_billed_at' => now()->subDays(30),
        ]);

        try {
            app(ProductSubscriptionFulfillmentService::class)->fulfillCycle($sub, 2, 450.0, 'txn_oos_2');
            $this->fail('Expected insufficient stock exception during out-of-stock subscription cycle fulfillment.');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertStringContainsString('Insufficient stock', $e->getMessage());
        }
        $this->assertDatabaseCount('orders', 1); // still only the manual $pendingOrder above
    }

    public function test_user_can_save_and_edit_encrypted_refund_payout_details_and_cod_return_snapshots_them(): void
    {
        [$user, $product, $inventory, $cart, $address] = $this->makeCustomerWithCartAndAddress(5, 500.0);
        $this->actingAs($user, 'web');

        $saveRes = $this->postJson(route('personal-info.refund-payout.update'), [
            'refund_payout_method' => 'upi',
            'refund_upi_id' => 'aarav.sharma@okicici',
        ]);
        $saveRes->assertOk()->assertJsonPath('success', true);

        $user->refresh();
        $this->assertSame('aarav.sharma@okicici', $user->refund_upi_id);
        $rawEncrypted = DB::table('users')->where('id', $user->id)->value('refund_upi_id');
        $this->assertNotSame('aarav.sharma@okicici', $rawEncrypted);

        // User can freely edit to Bank mode later
        $editRes = $this->postJson(route('personal-info.refund-payout.update'), [
            'refund_payout_method' => 'bank',
            'refund_bank_name' => 'HDFC Bank',
            'refund_bank_account_name' => 'Aarav Sharma',
            'refund_bank_account_number' => '987654321012',
            'refund_bank_ifsc' => 'HDFC0001234',
        ]);
        $editRes->assertOk()->assertJsonPath('success', true);
        $this->assertSame('987654321012', $user->fresh()->refund_bank_account_number);

        // COD Delivered Order Return snapshots refund payout details for Admin
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => 'delivered',
            'fulfillment_status' => 'fulfilled',
            'payment_method' => 'cod',
            'payment_status' => 'paid',
            'subtotal' => 500,
            'grand_total' => 500,
        ]);
        $orderItem = OrderItem::factory()->create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'quantity' => 1,
            'unit_price' => 500,
            'line_total' => 500,
        ]);
        OrderStatusHistory::create([
            'order_id' => $order->id,
            'from_status' => 'shipped',
            'to_status' => 'delivered',
            'created_at' => now()->subDay(),
        ]);

        $retRes = $this->post(route('user.orders.returns.store', $order), [
            'reason' => 'Damaged package',
            'comments' => 'Seal torn',
            'items' => [
                ['order_item_id' => $orderItem->id, 'quantity' => 1],
            ],
        ]);
        $retRes->assertSessionHas('success');

        $orderReturn = OrderReturn::firstOrFail();
        $payoutSnapshot = $orderReturn->refund_payout_snapshot;
        $this->assertIsArray($payoutSnapshot);
        $this->assertSame('bank', $payoutSnapshot['method'] ?? null);
        $this->assertSame('HDFC0001234', $payoutSnapshot['ifsc'] ?? null);
        $this->assertSame('987654321012', $payoutSnapshot['account_number'] ?? null);
    }

    public function test_audit_log_handles_array_values_and_expired_coupons_display_status_accurately(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::findOrCreate('view audit log', 'admin');
        Permission::findOrCreate('view coupons', 'admin');
        Permission::findOrCreate('view customers', 'admin');
        Permission::findOrCreate('view dashboard', 'admin');
        $role = Role::findOrCreate('Super Admin', 'admin');
        $role->givePermissionTo(['view audit log', 'view coupons', 'view customers', 'view dashboard']);

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        $order = Order::factory()->create(['status' => 'pending', 'payment_method' => 'razorpay', 'payment_status' => 'failed']);
        $this->actingAs($admin, 'admin');

        app(AuditService::class)->record(
            $order,
            'updated',
            ['tags' => ['nested' => 'old_val', 'list' => [1, 2]]],
            ['tags' => ['nested' => 'new_val', 'list' => [3, 4]]]
        );

        $auditRes = $this->get(route('admin.system.audit-log.index'));
        $auditRes->assertOk()->assertSee('nested');

        Coupon::create([
            'code' => 'EXPIRED2025',
            'name' => 'Expired Promo',
            'discount_type' => 'fixed_cart',
            'discount_value' => 25,
            'is_active' => true,
            'ends_at' => now()->subDay(),
        ]);
        Coupon::create([
            'code' => 'FUTURE2030',
            'name' => 'Future Promo',
            'discount_type' => 'fixed_cart',
            'discount_value' => 25,
            'is_active' => true,
            'starts_at' => now()->addDays(5),
        ]);

        $couponRes = $this->get(route('admin.ecommerce.coupons.index'));
        $couponRes->assertOk()
            ->assertSee('EXPIRED2025')
            ->assertSee('Expired')
            ->assertSee('Scheduled');

        // Dashboard metrics exclude unpaid/failed online orders & cancelled orders
        $buyer = User::factory()->create(['email' => 'buyer@example.com']);
        Order::factory()->create([
            'user_id' => $buyer->id,
            'status' => 'confirmed',
            'payment_method' => 'razorpay',
            'payment_status' => 'paid',
            'grand_total' => 1000,
            'created_at' => now(),
        ]);
        Order::factory()->create([
            'user_id' => $buyer->id,
            'status' => 'pending',
            'payment_method' => 'razorpay',
            'payment_status' => 'failed',
            'grand_total' => 9999,
            'created_at' => now(),
        ]);
        Order::factory()->create([
            'user_id' => $buyer->id,
            'status' => 'cancelled',
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'grand_total' => 8888,
            'created_at' => now(),
        ]);

        request()->merge(['preset' => 'today']);
        $overview = app(DashboardOverviewService::class)->stats();
        $this->assertSame(1, (int) ($overview['snapshot']['orders_today'] ?? 0));
        $this->assertSame(1000.0, (float) ($overview['stats']['average_order_value'] ?? 0));
        $this->assertArrayHasKey('previous', $overview);
        $this->assertArrayHasKey('abs_deltas', $overview);
    }
}
