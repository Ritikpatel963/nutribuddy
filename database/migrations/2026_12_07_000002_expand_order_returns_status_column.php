<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Expand `order_returns.status` from the original 4-value ENUM to a flexible string(40) column.
 *
 * Reason:
 * - Support additional return moderation & reverse-logistics statuses in the admin panel:
 *   `pickup_scheduled`, `pickup_done`, `in_transit`, and `product_received`.
 *
 * Affected tables & columns:
 * - `order_returns.status` (`enum` -> `string(40)` defaulting to `'pending'`)
 *
 * Data impact:
 * - Preserves all existing row values cleanly without data loss.
 *
 * Rollback limits & manual production steps:
 * - `down()` normalizes intermediate logistics states back to `'approved'` before re-applying the original 4-value enum.
 * - Run `php artisan migrate` manually during deployment per `.ai/DATABASE_RULES.md`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('order_returns', function (Blueprint $table) {
            $table->string('status', 40)->default('pending')->change();
        });
    }

    public function down(): void
    {
        DB::table('order_returns')
            ->whereNotIn('status', ['pending', 'approved', 'rejected', 'completed'])
            ->update(['status' => 'approved']);

        Schema::table('order_returns', function (Blueprint $table) {
            $table->enum('status', ['pending', 'approved', 'rejected', 'completed'])->default('pending')->change();
        });
    }
};
