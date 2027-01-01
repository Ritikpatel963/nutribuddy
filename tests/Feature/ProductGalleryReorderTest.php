<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductImage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ProductGalleryReorderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app[PermissionRegistrar::class]->forgetCachedPermissions();
        Storage::fake('public');
    }

    public function test_admin_can_reorder_and_remove_product_and_combo_gallery_images_idor_safely(): void
    {
        $admin = $this->makeAdmin(['view products', 'manage products']);

        $product = Product::factory()->create(['is_combo' => false]);
        $otherProduct = Product::factory()->create(['is_combo' => false]);
        $combo = Product::factory()->create(['is_combo' => true]);

        $imgA = $this->makeImage($product, 'products/a.webp', true, 0);
        $imgB = $this->makeImage($product, 'products/b.webp', false, 1);
        $imgC = $this->makeImage($product, 'products/c.webp', false, 2);
        $foreignImg = $this->makeImage($otherProduct, 'products/foreign.webp', true, 0);

        $comboImg1 = $this->makeImage($combo, 'products/combo1.webp', true, 0);
        $comboImg2 = $this->makeImage($combo, 'products/combo2.webp', false, 1);

        // Both edit & create pages render the shared gallery manager cleanly.
        $this->actingAs($admin, 'admin')->get(route('admin.ecommerce.products.create'))->assertOk()->assertSee('data-nb-gallery', false);
        $this->actingAs($admin, 'admin')->get(route('admin.ecommerce.products.edit', $product))->assertOk()->assertSee('data-nb-gallery', false)->assertSee('data-reorder-url', false);
        $this->actingAs($admin, 'admin')->get(route('admin.ecommerce.combos.create'))->assertOk()->assertSee('data-nb-gallery', false);
        $this->actingAs($admin, 'admin')->get(route('admin.ecommerce.combos.edit', $combo))->assertOk()->assertSee('data-nb-gallery', false)->assertSee('data-remove-item', false);

        // Reorder product images (C, A, B) while attempting to inject a foreign image ID.
        $this->actingAs($admin, 'admin')
            ->postJson(route('admin.ecommerce.products.images.reorder', $product), [
                'image_ids' => [$foreignImg->id, $imgC->id, $imgA->id, $imgB->id],
            ])
            ->assertOk()
            ->assertJson([
                'success' => true,
                'image_ids' => [$imgC->id, $imgA->id, $imgB->id],
                'primary_image_id' => $imgC->id,
            ]);

        $this->assertSame([$imgC->id, $imgA->id, $imgB->id], $product->fresh()->images->pluck('id')->all());
        $this->assertTrue((bool) $imgC->fresh()->is_primary);
        $this->assertFalse((bool) $imgA->fresh()->is_primary);
        // Foreign product image untouched.
        $this->assertSame($otherProduct->id, (int) $foreignImg->fresh()->product_id);
        $this->assertTrue((bool) $foreignImg->fresh()->is_primary);

        // Reorder combo pack images (2 -> 1).
        $this->actingAs($admin, 'admin')
            ->postJson(route('admin.ecommerce.products.images.reorder', $combo), [
                'image_ids' => [$comboImg2->id, $comboImg1->id],
            ])
            ->assertOk()
            ->assertJson(['primary_image_id' => $comboImg2->id]);

        $this->assertSame([$comboImg2->id, $comboImg1->id], $combo->fresh()->images->pluck('id')->all());

        // AJAX delete removes primary combo image & promotes remaining image to #1 / primary.
        $this->actingAs($admin, 'admin')
            ->deleteJson(route('admin.ecommerce.products.images.destroy', $comboImg2))
            ->assertOk()
            ->assertJson([
                'success' => true,
                'next_primary_id' => $comboImg1->id,
            ]);

        $this->assertDatabaseMissing('product_images', ['id' => $comboImg2->id]);
        $this->assertTrue((bool) $comboImg1->fresh()->is_primary);
        $this->assertSame(0, (int) $comboImg1->fresh()->sort_order);
        Storage::disk('public')->assertMissing('products/combo2.webp');
    }

    public function test_updating_product_with_mixed_existing_and_new_gallery_order_persists_exact_positions(): void
    {
        $admin = $this->makeAdmin(['view products', 'manage products']);
        $category = \App\Models\Category::factory()->create();
        $product = Product::factory()->create([
            'category_id' => $category->id,
            'is_combo' => false,
            'is_active' => true,
            'base_price' => 499,
        ]);
        $otherProduct = Product::factory()->create(['category_id' => $category->id]);

        $img1 = $this->makeImage($product, 'products/old1.webp', true, 0);
        $img2 = $this->makeImage($product, 'products/old2.webp', false, 1);
        $foreignImg = $this->makeImage($otherProduct, 'products/foreign2.webp', true, 0);

        $newA = \Illuminate\Http\UploadedFile::fake()->image('new-a.png', 200, 200);
        $newB = \Illuminate\Http\UploadedFile::fake()->image('new-b.png', 200, 200);

        // Place new:1 FIRST (#1 Primary), old img2 SECOND, new:0 THIRD, old img1 FOURTH, ignoring foreign image!
        $this->actingAs($admin, 'admin')
            ->put(route('admin.ecommerce.products.update', $product), [
                'name' => $product->name,
                'slug' => $product->slug,
                'sku' => $product->sku,
                'category_id' => $category->id,
                'product_type' => 'simple',
                'base_price' => 499,
                'is_active' => 1,
                'low_stock_threshold' => 5,
                'make_uploaded_primary' => 0,
                'images' => [$newA, $newB],
                'gallery_order' => [
                    'existing:'.$foreignImg->id,
                    'new:1',
                    'existing:'.$img2->id,
                    'new:0',
                    'existing:'.$img1->id,
                ],
            ])
            ->assertRedirect(route('admin.ecommerce.products.index'));

        $ordered = $product->fresh()->images()->get();
        $this->assertCount(4, $ordered);
        $this->assertSame([0, 1, 2, 3], $ordered->pluck('sort_order')->all());
        $this->assertTrue((bool) $ordered[0]->is_primary);
        $this->assertNotContains($ordered[0]->id, [$img1->id, $img2->id]); // new:1 is #1 Primary
        $this->assertSame($img2->id, $ordered[1]->id);
        $this->assertNotContains($ordered[2]->id, [$img1->id, $img2->id]); // new:0 is #3 between old images
        $this->assertSame($img1->id, $ordered[3]->id);
        $this->assertSame($otherProduct->id, (int) $foreignImg->fresh()->product_id);
    }

    public function test_view_only_admin_cannot_reorder_or_delete_gallery_images(): void
    {
        $viewer = $this->makeAdmin(['view products']);
        $product = Product::factory()->create();
        $img = $this->makeImage($product, 'products/protected.webp', true, 0);

        $this->actingAs($viewer, 'admin')
            ->postJson(route('admin.ecommerce.products.images.reorder', $product), ['image_ids' => [$img->id]])
            ->assertForbidden();

        $this->actingAs($viewer, 'admin')
            ->deleteJson(route('admin.ecommerce.products.images.destroy', $img))
            ->assertForbidden();

        $this->assertDatabaseHas('product_images', ['id' => $img->id]);
    }

    /** @param list<string> $permissions */
    private function makeAdmin(array $permissions): User
    {
        foreach (['view products', 'manage products'] as $name) {
            Permission::findOrCreate($name, 'admin');
        }
        $role = Role::create(['name' => 'GalleryRole '.uniqid(), 'guard_name' => 'admin']);
        $role->givePermissionTo($permissions);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $admin->assignRole($role);

        return $admin;
    }

    private function makeImage(Product $product, string $path, bool $isPrimary, int $sortOrder): ProductImage
    {
        Storage::disk('public')->put($path, 'fake-image-bytes');

        return ProductImage::create([
            'product_id' => $product->id,
            'image_path' => $path,
            'is_primary' => $isPrimary,
            'sort_order' => $sortOrder,
        ]);
    }
}
