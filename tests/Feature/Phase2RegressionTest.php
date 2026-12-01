<?php

namespace Tests\Feature;

use App\Http\Middleware\CheckDietSubscription;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Nutrition\Child;
use App\Models\Nutrition\ChildAssessment;
use App\Models\Nutrition\DietPlan;
use App\Models\Nutrition\DietPlanMeal;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductSubscription;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\SupportTicket;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\ProductSubscriptionFulfillmentService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class Phase2RegressionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_check_diet_subscription_middleware_redirects_to_valid_subscription_route(): void
    {
        $user = User::factory()->create();
        $request = Request::create('/test-diet-feature', 'GET');
        $request->setUserResolver(fn () => $user);

        $response = (new CheckDietSubscription)->handle($request, fn () => response('ok'));

        $this->assertTrue($response->isRedirect(route('subscription')));
    }

    public function test_subscription_fulfillment_persists_line_total_and_deducts_stock_once(): void
    {
        $taxRate = TaxRate::create(['name' => 'GST 18%', 'code' => 'GST18', 'rate' => 18, 'is_active' => true]);
        $category = Category::create(['name' => 'Wellness', 'slug' => 'wellness', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'name' => 'Immunity Gummies',
            'slug' => 'immunity-gummies',
            'sku' => 'IG-01',
            'base_price' => 500,
            'is_active' => true,
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '60 Pack',
            'sku' => 'IG-01-60',
            'price' => 500,
            'is_active' => true,
        ]);
        Inventory::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'stock_qty' => 10,
            'track_stock' => true,
            'is_in_stock' => true,
        ]);
        $plan = ProductSubscriptionPlan::create([
            'product_id' => $product->id,
            'duration_months' => 3,
            'month_1_price' => 450,
            'recurring_price' => 450,
            'is_active' => true,
        ]);
        $user = User::factory()->create();
        $subscription = ProductSubscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'product_id' => $product->id,
            'variant_id' => $variant->id,
            'cf_sub_reference' => 'PSUB_STOCK_1',
            'status' => 'PENDING',
            'cycles_completed' => 0,
            'max_cycles' => 3,
            'month_1_price' => 450,
            'recurring_price' => 450,
            'shipping_address' => ['name' => 'Parent', 'address_line_1' => '123 Road', 'city' => 'Mumbai', 'state' => 'Maharashtra', 'postal_code' => '400001'],
        ]);

        $order = app(ProductSubscriptionFulfillmentService::class)->fulfillCycle($subscription, 1, 450.00, 'PAY_1');

        $this->assertNotNull($order);
        $this->assertNotEmpty($order->invoice_number);
        $this->assertSame(9, (int) Inventory::where('product_variant_id', $variant->id)->value('stock_qty'));
        $this->assertSame(450.0, (float) $order->grand_total);
        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'sku' => 'IG-01-60',
            'line_total' => 381.36,
            'tax_amount' => 68.64,
        ]);
    }

    public function test_unapproved_diet_plan_cannot_be_downloaded_as_pdf(): void
    {
        $user = User::factory()->create();
        $child = Child::create(['user_id' => $user->id, 'name' => 'Asha', 'sex' => 'girl']);
        $assessment = ChildAssessment::create(['child_id' => $child->id, 'model_level' => 'basic']);
        DietPlan::create([
            'child_assessment_id' => $assessment->id,
            'status' => 'pending',
            'review_status' => 'pending_review',
            'plan_data' => [],
        ]);

        $this->actingAs($user)
            ->get(route('child.diet-chart.download-pdf', $child))
            ->assertRedirect()
            ->assertSessionHas('error', 'No approved diet plan found to download.');
    }

    public function test_subscription_verify_requires_auth_and_owner(): void
    {
        $owner = User::factory()->create();
        $attacker = User::factory()->create();
        $plan = SubscriptionPlan::create(['name' => 'Plus', 'slug' => 'plus', 'price' => 999, 'monthly_price' => 999, 'is_active' => true]);
        Subscription::create([
            'user_id' => $owner->id,
            'plan_id' => $plan->id,
            'cashfree_subscription_id' => 'sub_owner_only_123',
            'status' => 'INITIALIZED',
        ]);

        $this->getJson(route('subscription.verify', ['subscription_id' => 'sub_owner_only_123']))
            ->assertUnauthorized();

        $this->actingAs($attacker)
            ->getJson(route('subscription.verify', ['subscription_id' => 'sub_owner_only_123']))
            ->assertForbidden();
    }

    public function test_admin_support_ticket_reply_attributes_admin_guard_user(): void
    {
        Permission::findOrCreate('manage customers', 'admin');
        $role = Role::create(['name' => 'Support Agent', 'guard_name' => 'admin']);
        $role->givePermissionTo('manage customers');

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);
        $customer = User::factory()->create(['role' => 'customer']);

        $ticket = SupportTicket::create([
            'ticket_number' => 'TKT-ADMIN-1',
            'user_id' => $customer->id,
            'subject' => 'Order query',
            'priority' => 'medium',
            'message' => 'Need help',
            'status' => 'open',
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.support-tickets.reply', $ticket), [
                'message' => 'We are checking your order.',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('support_ticket_messages', [
            'support_ticket_id' => $ticket->id,
            'user_id' => $admin->id,
            'is_admin' => true,
        ]);
    }

    public function test_hardcoded_admin_email_does_not_bypass_gate_without_super_admin_role(): void
    {
        $user = User::factory()->create(['email' => 'admin@nutribuddy.com', 'role' => 'admin', 'is_active' => true]);

        $this->assertFalse(Gate::forUser($user)->allows('manage administration'));
    }

    public function test_diet_plan_meal_order_by_meal_time_works_cross_database(): void
    {
        $user = User::factory()->create();
        $child = Child::create(['user_id' => $user->id, 'name' => 'Dev', 'sex' => 'boy']);
        $assessment = ChildAssessment::create(['child_id' => $child->id, 'model_level' => 'basic']);
        $plan = DietPlan::create(['child_assessment_id' => $assessment->id, 'status' => 'active', 'review_status' => 'approved', 'plan_data' => []]);

        DietPlanMeal::create(['diet_plan_id' => $plan->id, 'meal_slot' => 'Dinner', 'day_index' => 0]);
        DietPlanMeal::create(['diet_plan_id' => $plan->id, 'meal_slot' => 'Breakfast', 'day_index' => 0]);
        DietPlanMeal::create(['diet_plan_id' => $plan->id, 'meal_slot' => 'Lunch', 'day_index' => 0]);

        $slots = DietPlanMeal::where('diet_plan_id', $plan->id)->orderByMealTime()->pluck('meal_slot')->all();

        $this->assertSame(['Breakfast', 'Lunch', 'Dinner'], $slots);
    }
}
