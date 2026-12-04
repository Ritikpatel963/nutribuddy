<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('diet_subscriptions', 'paused_by')) {
            Schema::table('diet_subscriptions', function (Blueprint $table) {
                $table->string('paused_by', 20)->nullable()->after('status');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('diet_subscriptions', 'paused_by')) {
            Schema::table('diet_subscriptions', function (Blueprint $table) {
                $table->dropColumn('paused_by');
            });
        }
    }
};
