<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                if (! Schema::hasColumn('users', 'refund_payout_method')) {
                    $table->string('refund_payout_method', 20)->nullable()->after('bio');
                }
                if (! Schema::hasColumn('users', 'refund_upi_id')) {
                    $table->text('refund_upi_id')->nullable()->after('refund_payout_method');
                }
                if (! Schema::hasColumn('users', 'refund_bank_account_name')) {
                    $table->string('refund_bank_account_name', 120)->nullable()->after('refund_upi_id');
                }
                if (! Schema::hasColumn('users', 'refund_bank_name')) {
                    $table->string('refund_bank_name', 120)->nullable()->after('refund_bank_account_name');
                }
                if (! Schema::hasColumn('users', 'refund_bank_account_number')) {
                    $table->text('refund_bank_account_number')->nullable()->after('refund_bank_name');
                }
                if (! Schema::hasColumn('users', 'refund_bank_ifsc')) {
                    $table->string('refund_bank_ifsc', 20)->nullable()->after('refund_bank_account_number');
                }
                if (! Schema::hasColumn('users', 'refund_details_updated_at')) {
                    $table->timestamp('refund_details_updated_at')->nullable()->after('refund_bank_ifsc');
                }
            });
        }

        if (Schema::hasTable('order_returns') && ! Schema::hasColumn('order_returns', 'refund_payout_snapshot')) {
            Schema::table('order_returns', function (Blueprint $table) {
                $table->text('refund_payout_snapshot')->nullable()->after('refund_amount');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('order_returns') && Schema::hasColumn('order_returns', 'refund_payout_snapshot')) {
            Schema::table('order_returns', function (Blueprint $table) {
                $table->dropColumn('refund_payout_snapshot');
            });
        }

        if (Schema::hasTable('users')) {
            Schema::table('users', function (Blueprint $table) {
                $cols = [
                    'refund_payout_method',
                    'refund_upi_id',
                    'refund_bank_account_name',
                    'refund_bank_name',
                    'refund_bank_account_number',
                    'refund_bank_ifsc',
                    'refund_details_updated_at',
                ];
                foreach ($cols as $col) {
                    if (Schema::hasColumn('users', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
