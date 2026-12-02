<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Store pre-synced Cashfree AutoPay plan IDs for storewide default subscription plans per product.
 *
 * Reason:
 * - Storewide default plans (`product_subscription_plans` where `product_id IS NULL`) apply to products that do not define custom tiers,
 *   but each product has its own name and `TaxRate` (`plan_recurring_amount` / `plan_max_amount`) on Cashfree.
 * - Storing `(product_id, plan_id) -> cashfree_plan_id` on product creation/update prevents repeated `/pg/plans` calls at checkout.
 *
 * Affected tables:
 * - `product_cashfree_subscription_plans` (new table)
 *
 * Data impact:
 * - New table only; existing rows in `product_subscription_plans` and `product_subscriptions` remain untouched.
 *
 * Rollback limits & manual production steps:
 * - Dropping the table removes cached Cashfree plan mappings for storewide default tiers (custom plans keep their own `cashfree_plan_id`).
 * - Run `php artisan migrate` manually during deployment per `.ai/DATABASE_RULES.md`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_cashfree_subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')
                ->constrained('products')
                ->onDelete('cascade');
            $table->foreignId('plan_id')
                ->constrained('product_subscription_plans')
                ->onDelete('cascade');
            $table->string('cashfree_plan_id', 120)->index();
            $table->unsignedSmallInteger('cashfree_plan_version')->default(1);
            $table->dateTime('cashfree_plan_synced_at')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'plan_id'], 'pcsp_product_plan_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_cashfree_subscription_plans');
    }
};
