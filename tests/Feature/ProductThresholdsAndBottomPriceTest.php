<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\TaxRate;
use App\Models\User;
use App\Services\InventoryBatchService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProductThresholdsAndBottomPriceTest extends TestCase
{
    use RefreshDatabase;

    private function productAdmin(): User
    {
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        $viewPerm = Permission::findOrCreate('view products', 'admin');
        $managePerm = Permission::findOrCreate('manage products', 'admin');
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->givePermissionTo([$viewPerm, $managePerm]);

        return $admin;
    }

    public function test_admin_can_configure_bottom_price_thresholds_and_validate_against_incl_gst_price(): void
    {
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $admin = $this->productAdmin();
        $category = Category::factory()->create(['is_active' => true]);
        $taxRate = TaxRate::factory()->create(['name' => 'GST 18%', 'code' => 'GST18', 'rate' => 18, 'is_active' => true]);

        // 500 base + 18% GST = 590 incl. GST -> bottom_price 600 must be rejected.
        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.products.store'), [
                'name' => 'Threshold Test Gummies',
                'category_id' => $category->id,
                'tax_rate_id' => $taxRate->id,
                'product_type' => 'simple',
                'base_price' => 500,
                'bottom_price' => 600,
                'low_stock_threshold' => 12,
                'expiry_alert_days' => 45,
                'reorder_cycle_days' => 28,
            ])
            ->assertSessionHasErrors('bottom_price');

        // bottom_price 520 (<= 590 incl. GST) must succeed and sync inventory threshold.
        $this->actingAs($admin, 'admin')
            ->post(route('admin.ecommerce.products.store'), [
                'name' => 'Threshold Test Gummies',
                'category_id' => $category->id,
                'tax_rate_id' => $taxRate->id,
                'product_type' => 'simple',
                'base_price' => 500,
                'bottom_price' => 520,
                'low_stock_threshold' => 12,
                'expiry_alert_days' => 45,
                'reorder_cycle_days' => 28,
                'track_stock' => 1,
                'is_active' => 1,
            ])
            ->assertRedirect(route('admin.ecommerce.products.index'));

        $product = Product::where('name', 'Threshold Test Gummies')->firstOrFail();
        $this->assertEquals(520.0, (float) $product->bottom_price);
        $this->assertSame(12, (int) $product->low_stock_threshold);
        $this->assertSame(45, (int) $product->expiry_alert_days);
        $this->assertSame(28, (int) $product->reorder_cycle_days);
        $this->assertSame(12, (int) Inventory::where('product_id', $product->id)->whereNull('product_variant_id')->value('low_stock_threshold'));
    }

    public function test_inventory_expiry_alerts_use_per_product_expiry_alert_days(): void
    {
        $admin = $this->productAdmin();
        $category = Category::factory()->create(['is_active' => true]);

        $product45 = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Long Alert Product',
            'expiry_alert_days' => 45,
            'is_active' => true,
        ]);
        $product10 = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Short Alert Product',
            'expiry_alert_days' => 10,
            'is_active' => true,
        ]);

        $batchService = app(InventoryBatchService::class);
        $batchService->createBatch([
            'product_id' => $product45->id,
            'batch_no' => 'BATCH-45D',
            'mfg_date' => now()->subMonth()->toDateString(),
            'expiry_date' => now()->addDays(40)->toDateString(),
            'manufacturer_name' => 'NutriLabs',
            'qty_received' => 10,
        ], $admin->id);

        $batchService->createBatch([
            'product_id' => $product10->id,
            'batch_no' => 'BATCH-10D-OK',
            'mfg_date' => now()->subMonth()->toDateString(),
            'expiry_date' => now()->addDays(20)->toDateString(),
            'manufacturer_name' => 'NutriLabs',
            'qty_received' => 10,
        ], $admin->id);

        $response = $this->actingAs($admin, 'admin')
            ->get(route('admin.ecommerce.inventory.index', ['expiry_status' => 'expiring_soon']))
            ->assertOk()
            ->assertSee('BATCH-45D');

        $filteredBatches = $response->viewData('batches')->pluck('batch_no')->all();
        $this->assertContains('BATCH-45D', $filteredBatches);
        $this->assertNotContains('BATCH-10D-OK', $filteredBatches);
        $this->assertSame(1, (int) ($response->viewData('kpis')['expiring_soon'] ?? 0));
    }
}
