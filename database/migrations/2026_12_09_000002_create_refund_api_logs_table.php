<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Create `refund_api_logs` table.
 *
 * Reason:
 * - Persist sanitized outbound refund API requests/responses, status sync calls, and inbound refund webhooks
 *   for Cashfree & Razorpay so admins can diagnose and retry refund errors.
 *
 * Affected tables & columns:
 * - New table `refund_api_logs` linked optionally to `orders`, `order_returns`, `payments`, and `users`.
 *
 * Data impact:
 * - Additive only.
 *
 * Rollback limits & manual production steps:
 * - `down()` drops `refund_api_logs`. Run `php artisan migrate` manually per `.ai/DATABASE_RULES.md`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('refund_api_logs')) {
            return;
        }

        Schema::create('refund_api_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('order_return_id')->nullable()->constrained('order_returns')->nullOnDelete();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->string('provider', 30)->index(); // cashfree | razorpay
            $table->string('direction', 20)->default('outbound_api')->index(); // outbound_api | status_sync | webhook_inbound
            $table->string('action', 50)->default('create_refund')->index();
            $table->string('gateway_order_id', 120)->nullable()->index();
            $table->string('gateway_payment_id', 120)->nullable()->index();
            $table->string('gateway_refund_id', 120)->nullable()->index();
            $table->string('merchant_refund_id', 120)->nullable()->index();
            $table->decimal('amount', 12, 2)->nullable();
            $table->char('currency', 3)->default('INR');
            $table->string('http_method', 10)->nullable();
            $table->string('endpoint', 255)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('status', 30)->default('queued')->index(); // queued | pending | success | failed | error
            $table->string('error_code', 100)->nullable();
            $table->text('error_message')->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->foreignId('initiated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable()->index();
            $table->timestamps();

            $table->index(['provider', 'status', 'created_at'], 'ral_provider_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refund_api_logs');
    }
};
