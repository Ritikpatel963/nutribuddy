<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration: Make users.email nullable for phone-OTP customers.
 *
 * Reason:
 * - Phone-OTP registration previously fabricated synthetic `{phone}@nutribuddy.com` addresses
 *   to satisfy the NOT NULL column constraint, polluting customer records and causing mail bounces.
 *
 * Affected tables:
 * - `users` (alters `email` column from NOT NULL to nullable while retaining its unique index).
 *
 * Data impact:
 * - Existing non-null rows remain untouched; new phone-OTP accounts store NULL until the customer
 *   supplies a real email address.
 *
 * Rollback limits & manual production steps:
 * - Rolling back to NOT NULL fails with a RuntimeException if any row currently has `email IS NULL`.
 * - Run `php artisan migrate` manually during deployment after reviewing `.ai/DATABASE_RULES.md`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('users')->whereNull('email')->exists()) {
            throw new RuntimeException('Cannot revert users.email to NOT NULL while rows contain NULL emails.');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable(false)->change();
        });
    }
};
