<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
