<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (! Schema::hasColumn('orders', 'billing_address_id')) {
                $table->foreignId('billing_address_id')
                    ->nullable()
                    ->after('shipping_country')
                    ->constrained('customer_addresses')
                    ->nullOnDelete();
            }

            if (! Schema::hasColumn('orders', 'billing_same_as_shipping')) {
                $table->boolean('billing_same_as_shipping')
                    ->default(true)
                    ->after('billing_address_id');
            }

            if (! Schema::hasColumn('orders', 'billing_name')) {
                $table->string('billing_name', 120)->nullable()->after('billing_same_as_shipping');
            }
            if (! Schema::hasColumn('orders', 'billing_phone')) {
                $table->string('billing_phone', 30)->nullable()->after('billing_name');
            }
            if (! Schema::hasColumn('orders', 'billing_address_line_1')) {
                $table->string('billing_address_line_1', 255)->nullable()->after('billing_phone');
            }
            if (! Schema::hasColumn('orders', 'billing_address_line_2')) {
                $table->string('billing_address_line_2', 255)->nullable()->after('billing_address_line_1');
            }
            if (! Schema::hasColumn('orders', 'billing_landmark')) {
                $table->string('billing_landmark', 255)->nullable()->after('billing_address_line_2');
            }
            if (! Schema::hasColumn('orders', 'billing_city')) {
                $table->string('billing_city', 100)->nullable()->after('billing_landmark');
            }
            if (! Schema::hasColumn('orders', 'billing_state')) {
                $table->string('billing_state', 100)->nullable()->after('billing_city');
            }
            if (! Schema::hasColumn('orders', 'billing_postal_code')) {
                $table->string('billing_postal_code', 20)->nullable()->after('billing_state');
            }
            if (! Schema::hasColumn('orders', 'billing_country')) {
                $table->string('billing_country', 80)->nullable()->after('billing_postal_code');
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'billing_address_id')) {
                $table->dropForeign(['billing_address_id']);
            }

            $columns = array_values(array_filter([
                'billing_address_id',
                'billing_same_as_shipping',
                'billing_name',
                'billing_phone',
                'billing_address_line_1',
                'billing_address_line_2',
                'billing_landmark',
                'billing_city',
                'billing_state',
                'billing_postal_code',
                'billing_country',
            ], fn (string $column): bool => Schema::hasColumn('orders', $column)));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
