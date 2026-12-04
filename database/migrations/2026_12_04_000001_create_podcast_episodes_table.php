<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('podcast_episodes', function (Blueprint $table) {
            $table->id();
            $table->string('youtube_url')->nullable();
            $table->string('tags')->nullable();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('expert_name')->nullable();
            $table->string('expert_designation')->nullable();
            $table->string('expert_image')->nullable();
            $table->string('host_label')->nullable()->default('Hosted by');
            $table->string('host_name')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('status')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('podcast_episodes');
    }
};
