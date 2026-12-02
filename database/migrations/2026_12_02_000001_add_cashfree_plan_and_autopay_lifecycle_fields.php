<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Add Cashfree AutoPay plan IDs, lifecycle tracking, and per-cycle idempotency fields.
 *
 * Reason:
 * - Pre-registering Cashfree plans during admin product plan save prevents redundant plan API calls at checkout.
 * - Customer Pause/Resume/Cancel/Renew workflows and GST invoice cycles require mandate/cycle metadata.
 *
 * Affected tables:
 * - `product_subscription_plans` (`cashfree_plan_id`, `cashfree_plan_version`, `cashfree_plan_synced_at`)
 * - `product_subscriptions` (`cashfree_plan_id`, `subscription_session_id`, `auth_url`, pause/cancel/payment failure fields, `user_id+status` index)
 * - `orders` (`subscription_cycle`, composite index `product_subscription_id + subscription_cycle`)
 *
 * Data impact:
 * - Additive nullable/defaulted columns only; existing rows remain intact.
 *
 * Rollback limits & manual production steps:
 * - Dropping new columns removes Cashfree plan-sync & AutoPay pause/failure audit columns.
 * - Run `php artisan migrate` manually during deployment per `.ai/DATABASE_RULES.md`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_subscription_plans', function (Blueprint $table) {
            $table->string('cashfree_plan_id', 120)->nullable()->after('sort_order')->index();
            $table->unsignedSmallInteger('cashfree_plan_version')->default(1)->after('cashfree_plan_id');
            $table->dateTime('cashfree_plan_synced_at')->nullable()->after('cashfree_plan_version');
        });

        Schema::table('product_subscriptions', function (Blueprint $table) {
            $table->string('cashfree_plan_id', 120)->nullable()->after('cf_sub_reference')->index();
            $table->string('subscription_session_id', 191)->nullable()->after('cashfree_plan_id');
            $table->text('auth_url')->nullable()->after('subscription_session_id');
            $table->dateTime('paused_at')->nullable()->after('last_billed_at');
            $table->dateTime('resumed_at')->nullable()->after('paused_at');
            $table->string('pause_reason', 500)->nullable()->after('resumed_at');
            $table->string('cancellation_reason', 500)->nullable()->after('cancelled_at');
            $table->string('last_payment_status', 40)->nullable()->after('cancellation_reason');
            $table->string('last_payment_id', 120)->nullable()->after('last_payment_status');
            $table->string('last_payment_failure_reason', 500)->nullable()->after('last_payment_id');
            $table->index(['user_id', 'status'], 'psub_user_status_idx');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedSmallInteger('subscription_cycle')->nullable()->after('product_subscription_id');
            $table->index(['product_subscription_id', 'subscription_cycle'], 'orders_psub_cycle_idx');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex('orders_psub_cycle_idx');
            $table->dropColumn('subscription_cycle');
        });

        Schema::table('product_subscriptions', function (Blueprint $table) {
            $table->dropIndex('psub_user_status_idx');
            $table->dropColumn([
                'cashfree_plan_id',
                'subscription_session_id',
                'auth_url',
                'paused_at',
                'resumed_at',
                'pause_reason',
                'cancellation_reason',
                'last_payment_status',
                'last_payment_id',
                'last_payment_failure_reason',
            ]);
        });

        Schema::table('product_subscription_plans', function (Blueprint $table) {
            $table->dropColumn([
                'cashfree_plan_id',
                'cashfree_plan_version',
                'cashfree_plan_synced_at',
            ]);
        });
    }
};
