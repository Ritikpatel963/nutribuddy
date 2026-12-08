<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('storefront_traffic_daily', function (Blueprint $table) {
            $table->id();
            $table->date('traffic_date')->unique();
            $table->unsignedBigInteger('sessions_count')->default(0);
            $table->unsignedBigInteger('page_views_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('storefront_traffic_daily');
    }
};
