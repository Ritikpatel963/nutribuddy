<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Create `order_return_histories` table.
 *
 * Reason:
 * - Track a complete immutable timeline of return status transitions, remarks, restocks,
 *   coin/benefit reversals, async gateway refund calls, and webhook settlements along with actor identity.
 *
 * Affected tables & columns:
 * - New table `order_return_histories` referencing `order_returns.id` and nullable `users.id`.
 *
 * Data impact:
 * - Additive only; existing return records remain intact.
 *
 * Rollback limits & manual production steps:
 * - `down()` drops `order_return_histories`. Run `php artisan migrate` manually per `.ai/DATABASE_RULES.md`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('order_return_histories')) {
            return;
        }

        Schema::create('order_return_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_return_id')->constrained('order_returns')->cascadeOnDelete();
            $table->string('from_status', 40)->nullable();
            $table->string('to_status', 40)->index();
            $table->string('event_type', 40)->default('status_change')->index();
            $table->string('actor_type', 20)->default('system'); // customer | admin | system | webhook
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_name', 120)->nullable();
            $table->text('remark')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['order_return_id', 'created_at'], 'orh_return_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_return_histories');
    }
};
