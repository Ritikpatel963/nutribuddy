<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\Category;
use App\Models\CustomerAddress;
use App\Models\Nutrition\Child;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\OrderReturnHistory;
use App\Models\Payment;
use App\Models\Product;
use App\Models\ProductSubscription;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\SubscriptionPlan;
use App\Models\TaxRate;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SecurityOwaspAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_login_and_cod_otp_never_leak_codes_in_json_and_enforce_lockout_and_reject_master_123456_on_local(): void
    {
        $user = User::factory()->create([
            'role' => 'customer',
            'phone' => '9876543210',
            'is_active' => true,
        ]);

        Setting::set('cod_enabled', '1');
        Setting::set('cod_otp_enabled', '1');
        Setting::set('cod_otp_bypass_on_failure', '0');

        config([
            'app.url' => 'http://127.0.0.1:8000',
            'app.debug' => true,
            'services.aisensy.enabled' => false,
        ]);

        // Even under local + localhost + debug=true + aisensy disabled, OTP must NEVER appear in JSON
        $this->app->detectEnvironment(fn () => 'local');

        $loginSendRes = $this->postJson(route('frontend.sendOtp'), [
            'phone' => '9876543210',
        ]);
        $loginSendRes->assertOk()
            ->assertJsonMissingPath('otp');
        $this->assertStringNotContainsString('123456', (string) $loginSendRes->getContent());

        // Master bypass code 123456 must be rejected on local/uat/production
        $this->postJson(route('frontend.verifyOtp'), [
            'phone' => '9876543210',
            'otp' => '123456',
        ])->assertStatus(422);

        // Lockout after 5 bad OTP guesses across IPs (tests per-phone cache lockout specifically)
        $user2 = User::factory()->create([
            'role' => 'customer',
            'phone' => '9876543211',
            'is_active' => true,
        ]);
        $this->withServerVariables(['REMOTE_ADDR' => '10.10.0.1'])
            ->postJson(route('frontend.sendOtp'), ['phone' => '9876543211'])
            ->assertOk();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $res = $this->withServerVariables(['REMOTE_ADDR' => '10.10.1.'.($attempt + 1)])
                ->postJson(route('frontend.verifyOtp'), [
                    'phone' => '9876543211',
                    'otp' => '000000',
                ]);
            $this->assertContains($res->status(), [422, 429]);
        }

        // 6th attempt is locked out with 429
        $lockedRes = $this->withServerVariables(['REMOTE_ADDR' => '10.10.1.99'])
            ->postJson(route('frontend.verifyOtp'), [
                'phone' => '9876543211',
                'otp' => '000000',
            ]);
        $this->assertSame(429, $lockedRes->status());

        // COD OTP on localhost must also never include `otp` or '123456' in JSON
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'is_active' => true,
            'base_price' => 499,
        ]);
        $cart = Cart::create(['user_id' => $user->id]);
        $cart->items()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_price' => 499,
        ]);

        $address = CustomerAddress::create([
            'user_id' => $user->id,
            'full_name' => 'Test Customer',
            'phone' => '9876543210',
            'address_line_1' => '22 MG Road',
            'city' => 'Ahmedabad',
            'state' => 'Gujarat',
            'postal_code' => '380001',
            'country' => 'India',
        ]);

        $codSendRes = $this->actingAs($user)->postJson(route('user.checkout.cod.send-otp'), [
            'address_id' => $address->id,
            'phone' => '9876543210',
        ]);
        $codSendRes->assertOk()
            ->assertJsonMissingPath('otp');
        $this->assertStringNotContainsString('123456', (string) $codSendRes->getContent());
    }

    public function test_subscription_checkout_blocks_cross_user_child_id_idor(): void
    {
        $attacker = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $victim = User::factory()->create(['role' => 'customer', 'is_active' => true]);

        $victimChild = Child::create([
            'user_id' => $victim->id,
            'name' => 'Victim Kid',
            'sex' => 'boy',
            'dob' => now()->subYears(7)->toDateString(),
        ]);

        SubscriptionPlan::create([
            'name' => 'Starter Plan',
            'slug' => 'starter-plan',
            'price' => 499,
            'monthly_price' => 499,
            'is_active' => true,
        ]);

        $this->actingAs($attacker)->postJson(route('subscription.checkout'), [
            'plan_slug' => 'starter-plan',
            'cycle' => 'monthly',
            'child_id' => $victimChild->id,
        ])->assertForbidden();
    }

    public function test_webhooks_enforce_secrets_signatures_and_timestamps_and_block_simulated_return_on_local(): void
    {
        // 1. AiSensy webhook fails closed when webhook_secret is missing outside testing
        $this->app->detectEnvironment(fn () => 'local');
        config(['services.aisensy.webhook_secret' => null]);

        $this->postJson(route('aisensy.webhook'), ['event' => 'message.status'])
            ->assertStatus(503);

        // 2. Product subscription webhook enforces signature on local env
        $this->postJson(route('webhooks.cashfree.product-subscription'), [
            'type' => 'SUBSCRIPTION_STATUS_CHANGED',
        ])->assertStatus(400);

        // 3. Diet Cashfree webhook rejects stale timestamps (> 5 mins) even with valid HMAC
        config([
            'services.cashfree.secret_key' => 'cf_test_secret_123',
            'services.cashfree.env' => 'sandbox',
        ]);
        $staleTimestamp = (string) now()->subMinutes(10)->timestamp;
        $rawBody = json_encode(['type' => 'PAYMENT_SUCCESS_WEBHOOK', 'data' => ['order' => ['order_id' => 'DIET_OLD']]]);
        $sig = base64_encode(hash_hmac('sha256', $staleTimestamp.$rawBody, 'cf_test_secret_123', true));

        $this->withHeaders([
            'x-webhook-timestamp' => $staleTimestamp,
            'x-webhook-signature' => $sig,
            'Content-Type' => 'application/json',
        ])->postJson(route('diet.payment.cashfree.webhook'), json_decode($rawBody, true))
            ->assertStatus(400)
            ->assertJsonFragment(['message' => 'Expired webhook timestamp.']);

        // 4. Simulated subscription return is blocked in non-testing env
        $owner = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $category = Category::factory()->create(['is_active' => true]);
        $product = Product::factory()->create(['category_id' => $category->id, 'is_active' => true, 'base_price' => 599]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Default Pack',
            'sku' => 'SUB-SIM-BLK',
            'price' => 599,
            'is_active' => true,
        ]);
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 3,
            'month_1_price' => 499,
            'recurring_price' => 499,
            'is_active' => true,
        ]);
        $sub = ProductSubscription::create([
            'user_id' => $owner->id,
            'plan_id' => $plan->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'cf_sub_reference' => 'PSUB_LOCAL_SIM_BLOCK',
            'cashfree_subscription_id' => 'CF_SUB_LOCAL_1',
            'status' => 'PENDING',
            'month_1_price' => 499,
            'recurring_price' => 499,
            'total_cycles' => 3,
            'billing_interval' => 'MONTHLY',
            'shipping_name' => 'Owner',
            'shipping_phone' => '9876543210',
            'shipping_address_line_1' => '123 Main',
            'shipping_city' => 'Ahmedabad',
            'shipping_state' => 'Gujarat',
            'shipping_postal_code' => '380001',
            'shipping_country' => 'India',
        ]);

        Http::fake([
            'https://sandbox.cashfree.com/*' => Http::response(['subscription_status' => 'INITIALIZED'], 200),
        ]);

        $this->actingAs($owner)
            ->get(route('subscribe.return', ['sub_ref' => $sub->cf_sub_reference, 'simulated' => 1]));

        $this->assertNotEquals('ACTIVE', $sub->fresh()->status);
        $this->assertSame('INITIALIZED', $sub->fresh()->status);
    }

    public function test_customer_order_and_return_json_hide_internal_admin_and_gateway_secrets(): void
    {
        $customer = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'name' => 'Hidden Ops Admin', 'email' => 'ops@internal.test', 'is_active' => true]);

        $order = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => 'delivered',
            'payment_method' => 'cashfree',
            'payment_status' => 'refunded',
            'admin_note' => 'SECRET INTERNAL ADMIN NOTE',
            'pricing_snapshot' => ['internal_margin' => 42],
        ]);

        Payment::create([
            'order_id' => $order->id,
            'provider' => 'cashfree',
            'transaction_type' => 'capture',
            'status' => 'success',
            'amount' => 999,
            'gateway_order_id' => $order->order_number,
            'gateway_payment_id' => 'cf_pay_123',
            'gateway_signature' => 'TOP_SECRET_SIGNATURE',
            'gateway_payload' => ['secret_internal_token' => 'abc123'],
        ]);

        $ret = OrderReturn::create([
            'order_id' => $order->id,
            'return_number' => 'RET-SEC-100',
            'status' => 'refund_processed',
            'reason' => 'Damaged box',
            'refund_amount' => 999,
            'admin_note' => 'SECRET RETURN NOTE',
            'refund_failure_reason' => 'Internal key mismatch',
            'refund_payout_snapshot' => ['account_number' => '999988887777'],
        ]);

        OrderReturnHistory::create([
            'order_return_id' => $ret->id,
            'from_status' => 'requested',
            'to_status' => 'refund_processed',
            'event_type' => 'status_changed',
            'actor_type' => 'admin',
            'actor_id' => $admin->id,
            'actor_name' => $admin->name,
        ]);

        $orderJson = $this->actingAs($customer)
            ->getJson(route('user.orders.show', $order))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('SECRET INTERNAL ADMIN NOTE', $orderJson);
        $this->assertStringNotContainsString('internal_margin', $orderJson);
        $this->assertStringNotContainsString('TOP_SECRET_SIGNATURE', $orderJson);
        $this->assertStringNotContainsString('secret_internal_token', $orderJson);
        $this->assertStringNotContainsString('ops@internal.test', $orderJson);

        $returnsJson = $this->actingAs($customer)
            ->getJson(route('user.orders.returns.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('SECRET RETURN NOTE', $returnsJson);
        $this->assertStringNotContainsString('999988887777', $returnsJson);
        $this->assertStringNotContainsString('Internal key mismatch', $returnsJson);
        $this->assertStringNotContainsString('SECRET INTERNAL ADMIN NOTE', $returnsJson);
    }

    public function test_pdp_avoids_duplicate_cart_onclick_and_subscription_checkout_script_has_no_tdz_reference_error(): void
    {
        $category = Category::factory()->create(['is_active' => true]);
        $taxRate = TaxRate::factory()->create(['rate' => 18, 'code' => 'GST18']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'is_active' => true,
            'name' => 'Clean Kid Shake',
            'slug' => 'clean-kid-shake',
            'base_price' => 799,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Chocolate 400g',
            'sku' => 'CKS-400',
            'price' => 799,
            'stock_qty' => 20,
            'is_active' => true,
        ]);
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 3,
            'month_1_price' => 699,
            'recurring_price' => 649,
            'is_active' => true,
        ]);

        // 1. PDP must not duplicate inline onclick alongside JS event listener on #pdpAddToCartBtn / #pdpBuyNowBtn
        $pdpHtml = $this->get(route('product.show', $product->slug))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="pdpAddToCartBtn"', $pdpHtml);
        $this->assertStringNotContainsString('onclick="handleAddToCart(', $pdpHtml);
        $this->assertStringNotContainsString('onclick="handleBuyNow(', $pdpHtml);

        // 2. Subscription checkout script must declare gstLabelEl before calling bindAddressBlock() (no TDZ crash)
        $user = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $checkoutHtml = $this->actingAs($user)
            ->get(route('subscribe.checkout', [
                'product_id' => $product->id,
                'plan_id' => $plan->id,
                'variant_id' => $variant->id,
            ]))
            ->assertOk()
            ->getContent();

        $gstDeclPos = strpos($checkoutHtml, 'const gstLabelEl = document.getElementById(\'gstLabel\');');
        $bindPos = strpos($checkoutHtml, "bindAddressBlock(\n");
        if ($bindPos === false) {
            $bindPos = strpos($checkoutHtml, 'bindAddressBlock(newBillingToggle');
        }
        $syncPos = strpos($checkoutHtml, 'syncShippingVisibility();');

        $this->assertNotFalse($gstDeclPos);
        $this->assertNotFalse($bindPos);
        $this->assertNotFalse($syncPos);
        $this->assertLessThan($bindPos, $gstDeclPos, 'gstLabelEl must be initialized before bindAddressBlock() runs sync()');
        $this->assertLessThan($syncPos, $gstDeclPos, 'gstLabelEl must be initialized before syncShippingVisibility()');
        $this->assertStringContainsString('subsSessionId: data.subscription_session_id', $checkoutHtml);
    }

    public function test_product_subscription_post_return_redirects_via_303_get_preserving_sub_ref_without_405(): void
    {
        // Cashfree cross-site POST return may arrive without a SameSite=Lax session cookie.
        // It must redirect 303 to authenticated GET /subscribe/payment/return with sanitized sub_ref (never 405).
        $postRes = $this->post('/subscribe/payment/return?sub_ref=PSUB_8ICCKC2UC1UW&simulated=1', [
            'extra_junk' => 'ignored',
        ]);

        $postRes->assertStatus(303)
            ->assertRedirect(route('subscribe.return', ['sub_ref' => 'PSUB_8ICCKC2UC1UW']));

        // Fallback when sub_ref arrives in POST body instead of query string
        $bodyPostRes = $this->post('/subscribe/payment/return', [
            'cf_sub_reference' => 'PSUB_BODY_REF_99<script>',
        ]);

        $bodyPostRes->assertStatus(303)
            ->assertRedirect(route('subscribe.return', ['sub_ref' => 'PSUB_BODY_REF_99script']));
    }

    public function test_product_subscription_sync_uses_merchant_sub_reference_when_numeric_cf_subscription_id_was_stored(): void
    {
        config([
            'services.cashfree.subscription_app_id' => 'cf-sub-app',
            'services.cashfree.subscription_secret_key' => 'cf-sub-secret',
            'services.cashfree.env' => 'sandbox',
        ]);

        $user = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $category = Category::factory()->create(['is_active' => true]);
        $taxRate = TaxRate::factory()->create(['rate' => 18, 'code' => 'GST18']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'is_active' => true,
            'base_price' => 699,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Red Grape 30 pcs',
            'sku' => 'BG-SYNC-30',
            'price' => 699,
            'is_active' => true,
        ]);
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 2,
            'month_1_price' => 699,
            'recurring_price' => 699,
            'is_active' => true,
        ]);
        $address = CustomerAddress::create([
            'user_id' => $user->id,
            'full_name' => 'test test',
            'phone' => '9878896923',
            'address_line_1' => '123 Main',
            'city' => 'Ahmedabad',
            'state' => 'Gujarat',
            'postal_code' => '380001',
            'country' => 'India',
        ]);

        $sub = ProductSubscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'address_id' => $address->id,
            'shipping_address' => [
                'name' => 'test test',
                'phone' => '9878896923',
                'address_line_1' => '123 Main',
                'city' => 'Ahmedabad',
                'state' => 'Gujarat',
                'postal_code' => '380001',
                'country' => 'India',
            ],
            'cf_sub_reference' => 'PSUB_6POUDWBZ7UFO',
            'cashfree_subscription_id' => '1483880935249821184',
            'status' => 'PENDING',
            'cycles_completed' => 0,
            'max_cycles' => 2,
            'month_1_price' => 699,
            'recurring_price' => 699,
        ]);

        Http::fake([
            'https://sandbox.cashfree.com/pg/subscriptions/1483880935249821184' => Http::response([
                'message' => 'Subscription does not exist for given subReferenceId: 1483880935249821184',
            ], 404),
            'https://sandbox.cashfree.com/pg/subscriptions/PSUB_6POUDWBZ7UFO' => Http::response([
                'subscription_id' => 'PSUB_6POUDWBZ7UFO',
                'cf_subscription_id' => '1483880935249821184',
                'subscription_status' => 'ACTIVE',
                'next_schedule_date' => '2027-01-08T00:00:00+05:30',
            ], 200),
            'https://sandbox.cashfree.com/pg/subscriptions/PSUB_6POUDWBZ7UFO/payments' => Http::response([
                [
                    'cf_payment_id' => 'CF_PAY_999',
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 699.00,
                    'cycle' => 1,
                ],
            ], 200),
        ]);

        $this->actingAs($user)
            ->post(route('user.product-subscriptions.sync', $sub))
            ->assertRedirect()
            ->assertSessionHas('success');

        $sub->refresh();
        $this->assertSame('ACTIVE', $sub->status);
        $this->assertSame('PSUB_6POUDWBZ7UFO', $sub->cashfree_subscription_id);
        $this->assertSame(1, $sub->cycles_completed);
        $this->assertDatabaseHas('orders', [
            'product_subscription_id' => $sub->id,
            'subscription_cycle' => 1,
            'payment_status' => 'paid',
        ]);
    }

    public function test_token_1rs_auth_payment_never_fulfills_cycle_1_and_pdf_invoice_avoids_117_percent_overflow(): void
    {
        config([
            'services.cashfree.subscription_app_id' => 'cf-sub-app',
            'services.cashfree.subscription_secret_key' => 'cf-sub-secret',
            'services.cashfree.env' => 'sandbox',
        ]);

        $user = User::factory()->create(['role' => 'customer', 'is_active' => true]);
        $category = Category::factory()->create(['is_active' => true]);
        $taxRate = TaxRate::factory()->create(['rate' => 5, 'code' => 'GST5']);
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'is_active' => true,
            'name' => 'Brain Booster Gummies',
            'base_price' => 749,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => 'Red Grape 30 pcs',
            'sku' => 'BG-AUTH-1RS',
            'price' => 749,
            'is_active' => true,
        ]);
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 2,
            'month_1_price' => 699,
            'recurring_price' => 749,
            'is_active' => true,
        ]);

        $sub = ProductSubscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'shipping_address' => [
                'name' => 'test test',
                'phone' => '918978896923',
                'address_line_1' => '123 Main',
                'city' => 'Ahmedabad',
                'state' => 'Gujarat',
                'postal_code' => '380001',
                'country' => 'India',
            ],
            'cf_sub_reference' => 'PSUB_TOKEN_1RS_GUARD',
            'cashfree_subscription_id' => 'PSUB_TOKEN_1RS_GUARD',
            'status' => 'PENDING',
            'cycles_completed' => 0,
            'max_cycles' => 2,
            'month_1_price' => 699,
            'recurring_price' => 749,
        ]);

        // Cashfree reports ACTIVE subscription + a Rs 1.00 AUTH verification payment (not Cycle 1).
        Http::fake([
            'https://sandbox.cashfree.com/pg/subscriptions/PSUB_TOKEN_1RS_GUARD' => Http::response([
                'subscription_id' => 'PSUB_TOKEN_1RS_GUARD',
                'subscription_status' => 'ACTIVE',
            ], 200),
            'https://sandbox.cashfree.com/pg/subscriptions/PSUB_TOKEN_1RS_GUARD/payments' => Http::response([
                [
                    'cf_payment_id' => 'CF_AUTH_1RS_TEST',
                    'payment_type' => 'AUTH',
                    'payment_status' => 'SUCCESS',
                    'payment_amount' => 1.00,
                    'authorization_details' => ['authorization_amount_refund' => true],
                ],
            ], 200),
        ]);

        $this->actingAs($user)
            ->post(route('user.product-subscriptions.sync', $sub))
            ->assertRedirect();

        $sub->refresh();
        $this->assertSame('ACTIVE', $sub->status);
        $this->assertSame(0, (int) $sub->cycles_completed);
        $this->assertDatabaseMissing('orders', ['product_subscription_id' => $sub->id]);

        // Webhook with Rs 1 AUTH payment must also be ignored
        $ts = (string) time();
        $whPayload = [
            'type' => 'SUBSCRIPTION_PAYMENT_SUCCESS',
            'data' => [
                'subscription_details' => ['subscription_id' => 'PSUB_TOKEN_1RS_GUARD'],
                'payment' => [
                    'cf_payment_id' => 'CF_WH_AUTH_1RS',
                    'payment_type' => 'AUTH',
                    'payment_amount' => 1.00,
                    'authorization_details' => ['authorization_amount_refund' => true],
                ],
            ],
        ];
        $whRaw = json_encode($whPayload);
        $whSig = base64_encode(hash_hmac('sha256', $ts.$whRaw, 'cf-sub-secret', true));

        $this->call('POST', route('webhooks.cashfree.product-subscription'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_WEBHOOK_SIGNATURE' => $whSig,
            'HTTP_X_WEBHOOK_TIMESTAMP' => $ts,
        ], $whRaw)
            ->assertOk()
            ->assertJson(['status' => 'ignored_token_auth_payment']);

        $this->assertDatabaseMissing('orders', ['product_subscription_id' => $sub->id]);

        // Invoice PDF layout must enforce table-layout: fixed and valid <= 100% column widths (never 117%)
        $order = Order::factory()->create([
            'user_id' => $user->id,
            'status' => 'processing',
            'payment_status' => 'paid',
            'subtotal' => 665.71,
            'tax_total' => 33.29,
            'gst_total' => 33.29,
            'grand_total' => 699.00,
            'shipping_state' => 'Gujarat',
        ]);
        $pdfHtml = view('pdf.invoices.order', [
            'order' => $order->fresh(['items.product', 'items.productVariant', 'payments']),
        ])->render();

        $this->assertStringContainsString('table-layout: fixed;', $pdfHtml);
        $this->assertStringContainsString('@page { margin:', $pdfHtml);
        $this->assertStringNotContainsString('width: 330px', $pdfHtml);
        $this->assertStringNotContainsString('width: 34%', $pdfHtml);

        $pdfDownload = $this->actingAs($user)
            ->get(route('user.orders.invoice-download', $order))
            ->assertOk();
        $this->assertStringStartsWith('%PDF-', $pdfDownload->getContent());
    }
}
