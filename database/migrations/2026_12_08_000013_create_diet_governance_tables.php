<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('parental_consents')) {
            Schema::create('parental_consents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('child_id')->nullable()->constrained('children')->nullOnDelete();
                $table->string('scope', 50);
                $table->string('consent_version', 30);
                $table->text('consent_text');
                $table->timestamp('consented_at');
                $table->timestamp('withdrawn_at')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'child_id', 'scope'], 'parental_consents_user_child_scope_idx');
            });
        }

        if (! Schema::hasTable('diet_data_access_logs')) {
            Schema::create('diet_data_access_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('actor_guard', 20)->default('admin');
                $table->string('actor_name', 255)->nullable();
                $table->string('action', 60);
                $table->string('subject_type', 60);
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->unsignedBigInteger('child_id')->nullable();
                $table->unsignedBigInteger('parent_user_id')->nullable();
                $table->json('context')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['child_id', 'created_at'], 'diet_access_logs_child_created_idx');
                $table->index(['actor_id', 'created_at'], 'diet_access_logs_actor_created_idx');
                $table->index(['parent_user_id', 'created_at'], 'diet_access_logs_parent_created_idx');
            });
        }

        if (! Schema::hasTable('child_data_deletion_requests')) {
            Schema::create('child_data_deletion_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->unsignedBigInteger('child_id')->nullable();
                $table->string('child_name_snapshot', 120);
                $table->text('reason')->nullable();
                $table->string('status', 30)->default('completed');
                $table->timestamp('requested_at');
                $table->timestamp('processed_at')->nullable();
                $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->json('summary')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('child_data_deletion_requests');
        Schema::dropIfExists('diet_data_access_logs');
        Schema::dropIfExists('parental_consents');
    }
};
