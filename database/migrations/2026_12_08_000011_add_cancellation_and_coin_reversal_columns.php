<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (! Schema::hasColumn('orders', 'cancellation_reason')) {
                    $table->string('cancellation_reason', 255)->nullable()->after('admin_note');
                }
                if (! Schema::hasColumn('orders', 'cancellation_note')) {
                    $table->text('cancellation_note')->nullable()->after('cancellation_reason');
                }
                if (! Schema::hasColumn('orders', 'cancelled_at')) {
                    $table->timestamp('cancelled_at')->nullable()->after('cancellation_note');
                }
                if (! Schema::hasColumn('orders', 'cancelled_by')) {
                    $table->foreignId('cancelled_by')->nullable()->after('cancelled_at')->constrained('users')->nullOnDelete();
                }
            });
        }

        if (Schema::hasTable('coin_transactions') && ! Schema::hasColumn('coin_transactions', 'reversed_amount')) {
            Schema::table('coin_transactions', function (Blueprint $table) {
                $table->unsignedInteger('reversed_amount')->default(0)->after('amount');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('coin_transactions') && Schema::hasColumn('coin_transactions', 'reversed_amount')) {
            Schema::table('coin_transactions', function (Blueprint $table) {
                $table->dropColumn('reversed_amount');
            });
        }

        if (Schema::hasTable('orders')) {
            Schema::table('orders', function (Blueprint $table) {
                if (Schema::hasColumn('orders', 'cancelled_by')) {
                    $table->dropConstrainedForeignId('cancelled_by');
                }
                foreach (['cancellation_reason', 'cancellation_note', 'cancelled_at'] as $col) {
                    if (Schema::hasColumn('orders', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
