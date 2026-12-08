<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_subscriptions', function (Blueprint $table) {
            if (! Schema::hasColumn('product_subscriptions', 'billing_address_id')) {
                $table->foreignId('billing_address_id')
                    ->nullable()
                    ->after('address_id')
                    ->constrained('customer_addresses')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('product_subscriptions', 'billing_same_as_shipping')) {
                $table->boolean('billing_same_as_shipping')
                    ->default(true)
                    ->after('shipping_address');
            }

            if (! Schema::hasColumn('product_subscriptions', 'billing_address')) {
                $table->json('billing_address')
                    ->nullable()
                    ->after('billing_same_as_shipping');
            }
        });
    }

    public function down(): void
    {
        Schema::table('product_subscriptions', function (Blueprint $table) {
            if (Schema::hasColumn('product_subscriptions', 'billing_address_id')) {
                $table->dropForeign(['billing_address_id']);
            }

            $columns = array_values(array_filter([
                'billing_address_id',
                'billing_same_as_shipping',
                'billing_address',
            ], fn (string $column): bool => Schema::hasColumn('product_subscriptions', $column)));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
