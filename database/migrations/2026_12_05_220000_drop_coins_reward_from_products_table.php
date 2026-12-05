<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products') && Schema::hasColumn('products', 'coins_reward')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('coins_reward');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'coins_reward')) {
            Schema::table('products', function (Blueprint $table) {
                $table->integer('coins_reward')->default(0)->after('base_price');
            });
        }
    }
};
