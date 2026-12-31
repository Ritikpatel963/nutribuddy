<?php

namespace Tests\Feature;

use App\Jobs\CancelShiprocketOrder;
use App\Jobs\PushOrderToShiprocket;
use App\Models\CoinTransaction;
use App\Models\DietSubscription;
use App\Models\Nutrition\Child;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Ecommerce\OrderReturnAdminService;
use App\Services\Ecommerce\OrderReturnService;
use App\Services\Loyalty\CoinLedgerService;
use App\Services\Notifications\AiSensyService;
use App\Services\Nutrition\DietPaymentService;
use App\Services\Payments\CashfreeSubscriptionService;
use App\Support\CsvSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Validation\ValidationException;
use Mockery;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class SecurityAuditFixesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
    }

    public function test_diet_cashfree_return_blocks_cross_subscription_reference_and_unpaid_active_mandate(): void
    {
        $owner = User::factory()->create(['role' => 'customer']);
        $plan = SubscriptionPlan::create([
            'name' => 'Pro Plan',
            'slug' => 'pro',
            'price' => 499,
            'monthly_price' => 499,
            'is_active' => true,
        ]);
        $child = Child::create([
            'user_id' => $owner->id,
            'name' => 'Aarav',
            'dob' => now()->subYears(6)->toDateString(),
            'sex' => 'boy',
        ]);
        $sub = DietSubscription::create([
            'user_id' => $owner->id,
            'child_id' => $child->id,
            'subscription_plan_id' => $plan->id,
            'model' => 'Pro (Monthly)',
            'status' => 'pending',
            'payment_status' => 'pending',
            'amount_paid' => 499,
            'razorpay_order_id' => 'sub_owner_123',
        ]);

        // Mismatched caller-supplied order_id must be rejected immediately.
        $resMismatch = app(DietPaymentService::class)->confirmCashfreeReturn('sub_other_999', (string) $sub->id, $owner);
        $this->assertFalse($resMismatch['success']);
        $this->assertTrue($resMismatch['forbidden'] ?? false);
        $this->assertSame('pending', $sub->fresh()->payment_status);

        // ACTIVE mandate with zero captured non-AUTH payment must NOT mark paid.
        $mock = Mockery::mock(CashfreeSubscriptionService::class);
        $mock->shouldReceive('getSubscription')->with('sub_owner_123')->andReturn([
            'subscription_status' => 'ACTIVE',
            'subscription_tags' => ['diet_subscription_id' => (string) $sub->id],
            'customer_details' => ['customer_id' => 'user_'.$owner->id],
        ]);
        $mock->shouldReceive('getSubscriptionPayments')->with('sub_owner_123')->andReturn([
            ['payment_status' => 'SUCCESS', 'payment_type' => 'AUTH', 'payment_amount' => 1.0, 'payment_currency' => 'INR'],
        ]);
        $this->app->instance(CashfreeSubscriptionService::class, $mock);

        $resUnpaid = app(DietPaymentService::class)->confirmCashfreeReturn('sub_owner_123', (string) $sub->id, $owner);
        $this->assertFalse($resUnpaid['success']);
        $this->assertTrue($resUnpaid['pending_approval'] ?? false);
        $this->assertSame('pending', $sub->fresh()->payment_status);
    }

    public function test_customer_update_blocks_targeting_admin_users(): void
    {
        Permission::findOrCreate('manage customers', 'admin');
        $staffRole = Role::create(['name' => 'CRM Staff', 'guard_name' => 'admin']);
        $staffRole->givePermissionTo('manage customers');
        $staff = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $staff->assignRole($staffRole);

        $targetAdmin = User::factory()->create(['role' => 'admin', 'email' => 'boss@example.com', 'is_active' => true]);

        $this->actingAs($staff, 'admin')
            ->put(route('admin.ecommerce.customers.update', $targetAdmin), [
                'name' => 'Hacked',
                'email' => 'attacker@example.com',
                'is_active' => 1,
            ])
            ->assertNotFound();

        $this->assertSame('boss@example.com', $targetAdmin->fresh()->email);
    }

    public function test_non_super_admin_cannot_assign_or_delete_super_admin(): void
    {
        Permission::findOrCreate('manage users', 'admin');
        $delegatedRole = Role::create(['name' => 'Staff Manager', 'guard_name' => 'admin']);
        $delegatedRole->givePermissionTo('manage users');
        $superRole = Role::findOrCreate('Super Admin', 'admin');

        $delegated = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $delegated->assignRole($delegatedRole);

        $super = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $super->assignRole($superRole);

        $this->actingAs($delegated, 'admin')
            ->postJson(route('admin.access-control.users.store'), [
                'name' => 'Escalated',
                'email' => 'esc@example.com',
                'password' => 'StrongPass123!',
                'role' => 'Super Admin',
                'status' => '1',
            ])
            ->assertForbidden();

        $this->actingAs($delegated, 'admin')
            ->deleteJson(route('admin.access-control.users.destroy', $super))
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $super->id]);
    }

    public function test_aisensy_endpoint_allowlist_blocks_ssrf_targets(): void
    {
        $this->assertTrue(AiSensyService::isAllowedEndpoint('https://backend.aisensy.com/campaign/t1/api/v2'));
        $this->assertFalse(AiSensyService::isAllowedEndpoint('http://backend.aisensy.com/campaign/t1/api/v2'));
        $this->assertFalse(AiSensyService::isAllowedEndpoint('https://169.254.169.254/latest/meta-data'));
        $this->assertFalse(AiSensyService::isAllowedEndpoint('https://evil.example.com/steal'));
        $this->assertFalse(AiSensyService::isAllowedEndpoint('https://user:pass@backend.aisensy.com/api'));
    }

    public function test_shiprocket_jobs_use_required_queue_traits(): void
    {
        $pushTraits = class_uses_recursive(PushOrderToShiprocket::class);
        $cancelTraits = class_uses_recursive(CancelShiprocketOrder::class);

        $this->assertArrayHasKey(InteractsWithQueue::class, $pushTraits);
        $this->assertArrayHasKey(SerializesModels::class, $pushTraits);
        $this->assertArrayHasKey(SerializesModels::class, $cancelTraits);
    }

    public function test_return_state_machine_blocks_online_jump_to_completed_and_excludes_cod_fee(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $onlineOrder = Order::factory()->create([
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
            'grand_total' => 500,
        ]);
        Payment::create([
            'order_id' => $onlineOrder->id,
            'provider' => 'cashfree',
            'transaction_type' => 'capture',
            'status' => 'success',
            'amount' => 500,
            'currency' => 'INR',
        ]);
        $ret = OrderReturn::create([
            'order_id' => $onlineOrder->id,
            'user_id' => $onlineOrder->user_id,
            'return_number' => 'RET-SEC-01',
            'reason' => 'damaged',
            'status' => 'approved',
            'refund_amount' => 500,
        ]);

        try {
            app(OrderReturnAdminService::class)->updateStatus($ret, [
                'status' => 'completed',
                'refund_amount' => 500,
            ], $admin->id);
            $this->fail('Expected ValidationException when jumping online return to completed.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('status', $e->errors());
        }

        // Per CodFeeNotRefundedTest policy, receivedAmountForOrder() returns the full received amount (incl. COD fee).
        $codOrder = Order::factory()->create([
            'payment_method' => 'cod',
            'grand_total' => 540,
            'pricing_snapshot' => ['cod_fee' => 40],
        ]);
        Payment::create([
            'order_id' => $codOrder->id,
            'provider' => 'cod',
            'transaction_type' => 'capture',
            'status' => 'success',
            'amount' => 540,
            'currency' => 'INR',
        ]);
        $this->assertSame(540.0, OrderReturnService::receivedAmountForOrder($codOrder));
    }

    public function test_coin_ledger_prevents_negative_balance_and_partial_return_cancel_double_refund(): void
    {
        $user = User::factory()->create(['coins_balance' => 100]);
        $order = Order::factory()->for($user)->create(['coins_redeemed' => 200]);

        try {
            app(CoinLedgerService::class)->spend($user, 150, $order);
            $this->fail('Expected ValidationException for insufficient coin balance.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('coins', $e->errors());
        }
        $this->assertSame(100, $user->fresh()->coins_balance);

        // Prior partial return already refunded 80 coins; cancellation must only refund remaining 120.
        CoinTransaction::create([
            'user_id' => $user->id,
            'order_id' => $order->id,
            'type' => 'refunded',
            'amount' => 80,
            'status' => CoinLedgerService::STATUS_AVAILABLE,
            'remaining' => 80,
            'idempotency_key' => "refund_redeem:{$order->id}:80",
            'description' => 'Partial refund',
        ]);

        $res = app(CoinLedgerService::class)->reverseForCancelledOrder($order);
        $this->assertSame(120, $res['refunded_redeemed']);
        $this->assertSame(220, $user->fresh()->coins_balance);
    }

    public function test_csv_sanitizer_escapes_formula_prefixes(): void
    {
        $this->assertSame("'=cmd|'/C calc'!A0", CsvSanitizer::escapeCell("=cmd|'/C calc'!A0"));
        $this->assertSame("'+123", CsvSanitizer::escapeCell('+123'));
        $this->assertSame("'-100", CsvSanitizer::escapeCell('-100'));
        $this->assertSame("'@SUM(A1)", CsvSanitizer::escapeCell('@SUM(A1)'));
        $this->assertSame('Normal Name', CsvSanitizer::escapeCell('Normal Name'));
    }

    public function test_aisensy_webhook_rejects_query_string_secret_and_accepts_header(): void
    {
        config()->set('services.aisensy.webhook_secret', 'top-secret-key');

        $this->postJson(route('aisensy.webhook', ['secret' => 'top-secret-key']), ['event' => 'status'])
            ->assertUnauthorized();

        $this->postJson(route('aisensy.webhook'), ['event' => 'status'], ['x-aisensy-secret' => 'top-secret-key'])
            ->assertOk();
    }

    public function test_non_super_admin_cannot_modify_custom_head_scripts(): void
    {
        Permission::findOrCreate('manage administration', 'admin');
        $role = Role::create(['name' => 'Settings Staff', 'guard_name' => 'admin']);
        $role->givePermissionTo('manage administration');
        $staff = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $staff->assignRole($role);

        Setting::set('custom_head_scripts', '<meta name="original" content="1">', 'general');

        $this->actingAs($staff, 'admin')
            ->post(route('admin.ecommerce.settings.general.update'), [
                'site_name' => 'NutriBuddy',
                'custom_head_scripts' => '<script>evil()</script>',
            ])
            ->assertRedirect();

        $this->assertSame('<meta name="original" content="1">', Setting::get('custom_head_scripts'));
    }
}
