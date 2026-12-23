<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Services\Ecommerce\OrderWorkflowService;
use Tests\TestCase;

class UserOrderDetailLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_detail_content_stays_inside_the_user_panel_theme_container(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->for($user)->create(['status' => 'processing']);

        $response = $this->actingAs($user)->get(route('user.orders.detail-page', $order));

        $response->assertOk();
        $this->assertMatchesRegularExpression(
            '/<div class="ud-panel-content panel-order">\s*<section class="user-panel-page-hero">.*?<div class="page">/s',
            $response->getContent(),
        );
    }

    public function test_order_detail_shows_existing_refund_amount_and_status(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->for($user)->create([
            'status' => 'cancelled',
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
        ]);
        Payment::factory()->for($order)->create([
            'provider' => 'cashfree',
            'transaction_type' => 'refund',
            'status' => 'processing',
            'amount' => 299,
            'notes' => 'Async refund queued by admin',
        ]);

        $this->actingAs($user)
            ->get(route('user.orders.detail-page', $order))
            ->assertOk()
            ->assertSee('Refund status')
            ->assertSee('Amount: â‚¹299.00')
            ->assertSee('Refund processing');
    }

    public function test_cancelled_paid_order_without_a_refund_shows_that_it_has_not_started(): void
    {
        $user = User::factory()->create();
        $order = Order::factory()->for($user)->create([
            'status' => 'cancelled',
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
        ]);

        $this->actingAs($user)
            ->get(route('user.orders.detail-page', $order))
            ->assertOk()
            ->assertSee('Refund has not been initiated yet.');
    }

    public function test_customer_order_timeline_hides_notes_from_admin_authored_history(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $order = Order::factory()->for($customer)->create(['status' => 'processing']);
        OrderStatusHistory::create([
            'order_id' => $order->id,
            'from_status' => 'processing',
            'to_status' => 'processing',
            'updated_by' => $admin->id,
            'note' => 'SECRET INTERNAL ADMIN NOTE',
        ]);

        $this->actingAs($customer)
            ->get(route('user.orders.detail-page', $order))
            ->assertOk()
            ->assertDontSee('SECRET INTERNAL ADMIN NOTE');
    }

    public function test_admin_cancellation_note_is_not_copied_to_customer_visible_order_history(): void
    {
        $customer = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);
        $order = Order::factory()->for($customer)->create([
            'status' => 'processing',
            'payment_method' => 'cashfree',
            'payment_status' => 'paid',
        ]);

        app(OrderWorkflowService::class)->updateStatusByAdmin($order, [
            'status' => 'cancelled',
            'admin_note' => 'SECRET INTERNAL CANCELLATION NOTE',
        ], $admin->id);

        $historyNote = $order->statusHistories()->latest('id')->value('note');
        $this->assertStringNotContainsString('SECRET INTERNAL CANCELLATION NOTE', (string) $historyNote);
        $order->forceFill(['cancellation_note' => 'SECRET INTERNAL CANCELLATION NOTE'])->save();

        $this->actingAs($customer)
            ->get(route('user.orders.detail-page', $order))
            ->assertOk()
            ->assertDontSee('SECRET INTERNAL CANCELLATION NOTE');
    }
}
