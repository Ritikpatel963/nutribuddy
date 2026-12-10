<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Add async gateway refund tracking columns on `order_returns` and `payments`.
 *
 * Reason:
 * - Track gateway refund IDs, merchant refund IDs, bank ARNs, initiation/completion timestamps,
 *   failure reasons, and return-level links on refund `Payment` rows.
 *
 * Affected tables & columns:
 * - `order_returns`: `gateway_refund_status`, `gateway_refund_id`, `merchant_refund_id`, `refund_arn`,
 *   `refund_initiated_at`, `refund_completed_at`, `refund_failure_reason`, `refund_initiated_by`.
 * - `payments`: `order_return_id`, `gateway_refund_id`, `merchant_refund_id`, `initiated_by`.
 *
 * Data impact:
 * - Nullable additive columns only; preserves all existing rows.
 *
 * Rollback limits & manual production steps:
 * - `down()` drops the added columns/foreign keys cleanly. Run `php artisan migrate` manually.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('order_returns')) {
            Schema::table('order_returns', function (Blueprint $table) {
                if (! Schema::hasColumn('order_returns', 'gateway_refund_status')) {
                    $table->string('gateway_refund_status', 30)->nullable()->index()->after('refund_payout_snapshot');
                }
                if (! Schema::hasColumn('order_returns', 'gateway_refund_id')) {
                    $table->string('gateway_refund_id', 120)->nullable()->index()->after('gateway_refund_status');
                }
                if (! Schema::hasColumn('order_returns', 'merchant_refund_id')) {
                    $table->string('merchant_refund_id', 120)->nullable()->index()->after('gateway_refund_id');
                }
                if (! Schema::hasColumn('order_returns', 'refund_arn')) {
                    $table->string('refund_arn', 120)->nullable()->after('merchant_refund_id');
                }
                if (! Schema::hasColumn('order_returns', 'refund_initiated_at')) {
                    $table->timestamp('refund_initiated_at')->nullable()->after('refund_arn');
                }
                if (! Schema::hasColumn('order_returns', 'refund_completed_at')) {
                    $table->timestamp('refund_completed_at')->nullable()->after('refund_initiated_at');
                }
                if (! Schema::hasColumn('order_returns', 'refund_failure_reason')) {
                    $table->text('refund_failure_reason')->nullable()->after('refund_completed_at');
                }
                if (! Schema::hasColumn('order_returns', 'refund_initiated_by')) {
                    $table->foreignId('refund_initiated_by')->nullable()->after('refund_failure_reason')->constrained('users')->nullOnDelete();
                }
            });
        }

        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table) {
                if (! Schema::hasColumn('payments', 'order_return_id')) {
                    $table->foreignId('order_return_id')->nullable()->after('order_id')->constrained('order_returns')->nullOnDelete();
                }
                if (! Schema::hasColumn('payments', 'gateway_refund_id')) {
                    $table->string('gateway_refund_id', 120)->nullable()->index()->after('gateway_payment_id');
                }
                if (! Schema::hasColumn('payments', 'merchant_refund_id')) {
                    $table->string('merchant_refund_id', 120)->nullable()->index()->after('gateway_refund_id');
                }
                if (! Schema::hasColumn('payments', 'initiated_by')) {
                    $table->foreignId('initiated_by')->nullable()->after('failure_reason')->constrained('users')->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('payments')) {
            Schema::table('payments', function (Blueprint $table) {
                if (Schema::hasColumn('payments', 'initiated_by')) {
                    $table->dropConstrainedForeignId('initiated_by');
                }
                if (Schema::hasColumn('payments', 'order_return_id')) {
                    $table->dropConstrainedForeignId('order_return_id');
                }
                foreach (['gateway_refund_id', 'merchant_refund_id'] as $col) {
                    if (Schema::hasColumn('payments', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('order_returns')) {
            Schema::table('order_returns', function (Blueprint $table) {
                if (Schema::hasColumn('order_returns', 'refund_initiated_by')) {
                    $table->dropConstrainedForeignId('refund_initiated_by');
                }
                foreach ([
                    'gateway_refund_status',
                    'gateway_refund_id',
                    'merchant_refund_id',
                    'refund_arn',
                    'refund_initiated_at',
                    'refund_completed_at',
                    'refund_failure_reason',
                ] as $col) {
                    if (Schema::hasColumn('order_returns', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
