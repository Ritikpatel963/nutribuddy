<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('podcast_shorts', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->string('youtube_url');
            $table->integer('sort_order')->default(0);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('podcast_short_category_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('podcast_short_id')
                ->constrained('podcast_shorts')
                ->cascadeOnDelete();
            $table->foreignId('podcast_short_category_id')
                ->constrained('podcast_short_categories')
                ->cascadeOnDelete();

            $table->unique(['podcast_short_id', 'podcast_short_category_id'], 'podcast_short_cat_link_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('podcast_short_category_links');
        Schema::dropIfExists('podcast_shorts');
    }
};
