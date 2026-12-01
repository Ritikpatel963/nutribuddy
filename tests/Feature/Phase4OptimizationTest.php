<?php

namespace Tests\Feature;

use App\Exports\Orders\OrdersDataSheet;
use App\Exports\Orders\OrdersExport;
use App\Exports\Orders\OrdersSummarySheet;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\Setting;
use App\Models\TaxRate;
use App\Models\User;
use App\Notifications\NewContactLeadNotification;
use App\Notifications\NewOrderNotification;
use App\Notifications\NewReturnNotification;
use App\Notifications\NewSupportTicketNotification;
use App\Services\Storefront\HomePageDataService;
use App\Support\StorefrontCache;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class Phase4OptimizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_setting_get_caches_all_keys_in_one_query_and_invalidates_on_set(): void
    {
        Setting::set('site_name', 'NutriBuddy Test');
        Setting::set('store_state', 'Karnataka');
        StorefrontCache::forgetSettings();

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->assertSame('NutriBuddy Test', Setting::get('site_name'));
        $this->assertSame('Karnataka', Setting::get('store_state'));
        $this->assertSame('fallback', Setting::get('nonexistent_key_123', 'fallback'));

        $queries = collect(DB::getQueryLog())
            ->filter(fn ($entry) => str_contains($entry['query'], 'settings'));
        DB::disableQueryLog();

        $this->assertCount(1, $queries);

        Setting::set('site_name', 'NutriBuddy Updated');
        $this->assertSame('NutriBuddy Updated', Setting::get('site_name'));
    }

    public function test_homepage_and_catalog_meta_caches_are_populated_and_invalidated_on_product_save(): void
    {
        $category = Category::factory()->create(['is_active' => true]);
        $taxRate = TaxRate::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'tax_rate_id' => $taxRate->id,
            'is_active' => true,
        ]);

        app(HomePageDataService::class)->get();
        $this->assertTrue(Cache::has(StorefrontCache::HOME_PAGE_DATA));

        $this->get(route('product'))->assertOk();
        $this->assertTrue(Cache::has('storefront.product_catalog_meta.v3'));

        // Updating a product busts both homepage and catalog v3 caches automatically.
        $product->update(['name' => $product->name . ' V2']);

        $this->assertFalse(Cache::has(StorefrontCache::HOME_PAGE_DATA));
        $this->assertFalse(Cache::has('storefront.product_catalog_meta.v3'));
    }

    public function test_customer_show_computes_accurate_sql_aggregated_order_stats(): void
    {
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        Permission::findOrCreate('view customers', 'admin');
        $role = Role::findOrCreate('CRM Viewer', 'admin');
        $role->givePermissionTo('view customers');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        $customer = User::factory()->create(['role' => 'customer']);

        $paid1 = Order::factory()->create([
            'user_id' => $customer->id,
            'status' => 'delivered',
            'payment_status' => 'paid',
            'grand_total' => 500,
            'placed_at' => now()->subDays(10),
        ]);
        Order::factory()->create([
            'user_id' => $customer->id,
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'grand_total' => 300,
            'placed_at' => now()->subDays(2),
        ]);
        Order::factory()->create([
            'user_id' => $customer->id,
            'status' => 'cancelled',
            'payment_status' => 'failed',
            'grand_total' => 999,
            'placed_at' => now()->subDay(),
        ]);
        OrderReturn::create([
            'order_id' => $paid1->id,
            'user_id' => $customer->id,
            'return_number' => 'RET-P4-001',
            'status' => 'pending',
            'reason' => 'Damaged',
            'refund_amount' => 500,
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.customers.show', $customer))
            ->assertOk();

        $stats = $response->viewData('stats');
        $this->assertSame(3, $stats['orders_placed']);
        $this->assertSame(1, $stats['orders_cancelled']);
        $this->assertSame(800.0, $stats['lifetime_spend']);
        $this->assertSame(400.0, $stats['average_order']);
        $this->assertSame(1, $stats['returns']);
        $this->assertNotNull($stats['last_order_at']);
    }

    public function test_orders_export_uses_query_and_sql_aggregates_cleanly(): void
    {
        $category = Category::factory()->create();
        $product = Product::factory()->create(['category_id' => $category->id]);
        $order = Order::factory()->create([
            'status' => 'confirmed',
            'payment_method' => 'cashfree',
            'subtotal' => 450,
            'tax_total' => 50,
            'grand_total' => 500,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku ?? 'SKU-EXP-1',
            'quantity' => 1,
            'unit_price' => 450,
            'line_total' => 500,
        ]);

        $query = Order::query()->with(['items.product:id,name', 'items.productVariant:id,name'])->withCount('items');
        $export = new OrdersExport($query, ['status' => 'confirmed']);
        $sheets = $export->sheets();

        $this->assertInstanceOf(OrdersSummarySheet::class, $sheets[0]);
        $this->assertInstanceOf(OrdersDataSheet::class, $sheets[1]);

        $summaryRows = $sheets[0]->array();
        $this->assertSame(1, $summaryRows[6][1]); // Total Orders row
        $this->assertSame(500, $sheets[1]->chunkSize());

        $mapped = $sheets[1]->map($query->firstOrFail());
        $this->assertSame((string) $order->order_number, (string) $mapped[0]);
    }

    public function test_admin_notifications_implement_should_queue_and_dompdf_disables_remote(): void
    {
        foreach ([
            NewOrderNotification::class,
            NewReturnNotification::class,
            NewContactLeadNotification::class,
            NewSupportTicketNotification::class,
        ] as $notificationClass) {
            $this->assertTrue(is_subclass_of($notificationClass, ShouldQueue::class));
        }

        $this->assertFalse((bool) config('dompdf.options.enable_remote'));
    }
}
