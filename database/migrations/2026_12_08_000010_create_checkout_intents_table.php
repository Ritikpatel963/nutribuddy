<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('checkout_intents')) {
            return;
        }

        Schema::create('checkout_intents', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 120)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('payment_method', 30);
            $table->string('status', 30)->default('initiated');
            $table->string('gateway_order_ref', 80)->unique();
            $table->string('gateway_session_id', 255)->nullable();
            $table->string('razorpay_order_id', 100)->nullable()->index();
            $table->decimal('amount', 10, 2);
            $table->string('currency', 10)->default('INR');
            $table->json('payload_snapshot');
            $table->text('failure_reason')->nullable();
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status'], 'checkout_intents_user_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checkout_intents');
    }
};
