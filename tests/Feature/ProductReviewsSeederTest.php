<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductReview;
use Database\Seeders\ProductReviewsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductReviewsSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_populates_uneven_unique_active_reviews_per_product_idempotently(): void
    {
        $category = Category::factory()->create();

        $brain = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'DHA + Brahmi Brain Gummies',
            'slug' => 'dha-brahmi-brain-gummies',
            'is_active' => true,
        ]);

        $winter = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Winter Shield',
            'slug' => 'winter-shield',
            'is_combo' => true,
            'is_active' => true,
        ]);

        $kadha = Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Tasty Kadha',
            'slug' => 'tasty-kadha',
            'is_active' => true,
        ]);

        $this->seed(ProductReviewsSeeder::class);
        $firstCounts = collect([$brain, $winter, $kadha])
            ->mapWithKeys(fn (Product $p) => [
                $p->id => ProductReview::query()->where('product_id', $p->id)->where('is_active', true)->count(),
            ]);

        // Re-running must be strictly idempotent
        $this->seed(ProductReviewsSeeder::class);

        $counts = [];
        foreach ([$brain, $winter, $kadha] as $product) {
            $reviews = ProductReview::query()
                ->where('product_id', $product->id)
                ->where('is_active', true)
                ->get();

            $count = $reviews->count();
            $counts[] = $count;

            $this->assertSame($firstCounts[$product->id], $count);
            $this->assertGreaterThanOrEqual(ProductReviewsSeeder::MIN_PER_PRODUCT, $count);
            $this->assertLessThanOrEqual(ProductReviewsSeeder::MAX_PER_PRODUCT, $count);
            $this->assertNotSame(0, $count % 5, 'Seeded counts should stay uneven rather than round multiples of 5.');
            $this->assertSame($count, $reviews->pluck('user_id')->unique()->count());
            $this->assertSame($count, $reviews->pluck('comment')->unique()->count());
            $this->assertTrue($reviews->every(fn (ProductReview $r) => $r->rating >= 3 && $r->rating <= 5));
            $this->assertGreaterThanOrEqual(20, $reviews->filter(fn (ProductReview $r) => strlen((string) $r->comment) >= 180)->count(), 'Expected a realistic share of detailed multi-sentence parent reviews.');
            $this->assertGreaterThanOrEqual(20, $reviews->filter(fn (ProductReview $r) => strlen((string) $r->comment) <= 60)->count(), 'Expected concise casual parent reviews as well.');
        }

        $this->assertCount(3, array_unique($counts), 'Each product should have an uneven, distinct review count.');
    }
}
