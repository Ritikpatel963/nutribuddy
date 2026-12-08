<?php

namespace Tests\Feature;

use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class AdminCustomerFilterTest extends TestCase
{
    use RefreshDatabase;

    private function makeCustomerAdmin(): User
    {
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        $viewPerm = Permission::firstOrCreate(['name' => 'view customers', 'guard_name' => 'admin']);
        $managePerm = Permission::firstOrCreate(['name' => 'manage customers', 'guard_name' => 'admin']);

        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->givePermissionTo([$viewPerm, $managePerm]);

        return $admin;
    }

    private function createCustomerWithAddress(array $userAttrs, array $addressAttrs): User
    {
        $customer = User::factory()->create(array_merge([
            'role' => 'customer',
            'is_active' => true,
        ], $userAttrs));

        CustomerAddress::create(array_merge([
            'user_id' => $customer->id,
            'label' => 'Home',
            'full_name' => $customer->name,
            'phone' => '9876500001',
            'email' => $customer->email,
            'address_line_1' => '12 MG Road',
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'postal_code' => '411001',
            'country' => 'India',
            'is_default_shipping' => true,
            'is_default_billing' => true,
        ], $addressAttrs));

        return $customer;
    }

    public function test_state_filter_matches_customers_using_both_state_code_and_state_name(): void
    {
        $admin = $this->makeCustomerAdmin();

        $maharashtraCustomer = $this->createCustomerWithAddress(
            ['name' => 'Rohan Sharma', 'email' => 'rohan@example.com'],
            ['city' => 'Pune', 'state' => 'Maharashtra']
        );
        $andhraCustomer = $this->createCustomerWithAddress(
            ['name' => 'Kavya Reddy', 'email' => 'kavya@example.com'],
            ['city' => 'Guntur', 'state' => 'Andhra Pradesh', 'postal_code' => '522001']
        );

        // Selecting "Maharashtra" from the dropdown sends state=27.
        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.customers.index', ['state' => '27']))
            ->assertOk()
            ->assertSee($maharashtraCustomer->name)
            ->assertDontSee($andhraCustomer->name);

        // Passing state name directly also resolves properly.
        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.customers.index', ['state' => 'Andhra Pradesh']))
            ->assertOk()
            ->assertSee($andhraCustomer->name)
            ->assertDontSee($maharashtraCustomer->name);
    }

    public function test_combined_state_and_city_filter_does_not_cross_match_different_addresses(): void
    {
        $admin = $this->makeCustomerAdmin();

        $mumbaiCustomer = $this->createCustomerWithAddress(
            ['name' => 'Neha Desai', 'email' => 'neha@example.com'],
            ['city' => 'Mumbai', 'state' => 'Maharashtra']
        );

        // Customer has Address 1 in Mumbai (Maharashtra) and Address 2 in Guntur (Andhra Pradesh).
        // Filtering Andhra Pradesh (28) + Mumbai must NOT match this customer.
        CustomerAddress::create([
            'user_id' => $mumbaiCustomer->id,
            'label' => 'Work',
            'full_name' => $mumbaiCustomer->name,
            'phone' => '9876500099',
            'email' => $mumbaiCustomer->email,
            'address_line_1' => '45 Beach Road',
            'city' => 'Guntur',
            'state' => 'Andhra Pradesh',
            'postal_code' => '522002',
            'country' => 'India',
            'is_default_shipping' => false,
            'is_default_billing' => false,
        ]);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.customers.index', ['state' => '28', 'city' => 'Mumbai']))
            ->assertOk()
            ->assertDontSee($mumbaiCustomer->name)
            ->assertSee('No customers matched the selected filters.');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.customers.index', ['state' => '28', 'city' => 'Guntur']))
            ->assertOk()
            ->assertSee($mumbaiCustomer->name)
            ->assertSee('Guntur');
    }

    public function test_search_status_and_order_fallback_filters_work_correctly(): void
    {
        $admin = $this->makeCustomerAdmin();

        $activeByOrder = User::factory()->create([
            'role' => 'customer',
            'name' => 'Vikram Nair',
            'email' => 'vikram@example.com',
            'phone' => null,
            'is_active' => true,
        ]);
        Order::factory()->create([
            'user_id' => $activeByOrder->id,
            'shipping_city' => 'Kochi',
            'shipping_state' => 'Kerala',
        ]);

        $inactiveCustomer = $this->createCustomerWithAddress(
            ['name' => 'Inactive Priya', 'email' => 'priya@example.com', 'phone' => null, 'is_active' => false],
            ['city' => 'Indore', 'state' => 'Madhya Pradesh', 'phone' => '9123456789', 'postal_code' => '452001']
        );

        // Status filter: inactive vs active
        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.customers.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertSee($inactiveCustomer->name)
            ->assertDontSee($activeByOrder->name);

        // Search by address phone even when users.phone is null
        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.customers.index', ['search' => '9123456789']))
            ->assertOk()
            ->assertSee($inactiveCustomer->name)
            ->assertDontSee($activeByOrder->name);

        // Search by customer #ID
        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.customers.index', ['search' => '#'.$activeByOrder->id]))
            ->assertOk()
            ->assertSee($activeByOrder->name)
            ->assertDontSee($inactiveCustomer->name);

        // Order fallback city filter without state
        $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.customers.index', ['city' => 'Kochi']))
            ->assertOk()
            ->assertSee($activeByOrder->name)
            ->assertDontSee($inactiveCustomer->name);
    }

    public function test_customers_cities_endpoint_supports_state_code_name_and_all_states(): void
    {
        $admin = $this->makeCustomerAdmin();

        $this->createCustomerWithAddress(
            ['name' => 'Aarav Patel', 'email' => 'aarav@example.com'],
            ['city' => 'Navi Mumbai Custom', 'state' => 'Maharashtra']
        );

        $this->actingAs($admin, 'admin')
            ->getJson(route('admin.ecommerce.customers.cities', ['state' => '27']))
            ->assertOk()
            ->assertJsonFragment(['Pune'])
            ->assertJsonFragment(['Navi Mumbai Custom']);

        $this->actingAs($admin, 'admin')
            ->getJson(route('admin.ecommerce.customers.cities', ['state' => 'Maharashtra']))
            ->assertOk()
            ->assertJsonFragment(['Pune']);

        $this->actingAs($admin, 'admin')
            ->getJson(route('admin.ecommerce.customers.cities'))
            ->assertOk()
            ->assertJsonFragment(['Navi Mumbai Custom']);
    }
}
