<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('ingredients_heading')->nullable()->after('faq_title');
            $table->string('ingredients_title')->nullable()->after('ingredients_heading');
            $table->text('ingredients_subtitle')->nullable()->after('ingredients_title');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['ingredients_heading', 'ingredients_title', 'ingredients_subtitle']);
        });
    }
};
