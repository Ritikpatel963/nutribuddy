<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('podcast_leads', function (Blueprint $table) {
            $table->id();
            $table->string('lead_type', 30)->index(); // 'question' or 'guest'
            $table->string('name', 120)->nullable();
            $table->string('child_age', 50)->nullable();
            $table->string('expertise', 150)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->text('message');
            $table->string('status', 30)->default('new')->index();
            $table->text('admin_note')->nullable();
            $table->timestamps();

            $table->index(['lead_type', 'status'], 'podcast_leads_type_status_idx');
            $table->index('created_at', 'podcast_leads_created_at_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('podcast_leads');
    }
};
