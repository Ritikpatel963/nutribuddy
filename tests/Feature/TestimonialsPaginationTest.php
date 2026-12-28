<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductReview;
use App\Models\User;
use Database\Seeders\ProductReviewsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TestimonialsPaginationTest extends TestCase
{
    use RefreshDatabase;

    public function test_testimonials_page_paginates_text_reviews_without_dumping_all_rows_and_preserves_filters(): void
    {
        $category = Category::factory()->create();
        $productA = Product::factory()->create(['category_id' => $category->id, 'name' => 'Alpha Gummies', 'is_active' => true]);
        $productB = Product::factory()->create(['category_id' => $category->id, 'name' => 'Beta Kadha', 'is_active' => true]);
        $user = User::factory()->create(['name' => 'Parent Tester']);

        foreach (range(1, 14) as $i) {
            ProductReview::create([
                'product_id' => $productA->id,
                'user_id' => $user->id,
                'rating' => $i <= 5 ? 3 : 5,
                'comment' => "Alpha review #{$i}",
                'created_at' => now()->subMinutes(100 - $i),
                'is_active' => true,
            ]);
        }

        foreach (range(1, 3) as $i) {
            ProductReview::create([
                'product_id' => $productB->id,
                'user_id' => $user->id,
                'rating' => 4,
                'comment' => "Beta review #{$i}",
                'created_at' => now()->subMinutes(10 - $i),
                'is_active' => true,
            ]);
        }

        // Page 1 shows Featured Story + max 9 grid cards, plus pagination bar (17 total - 1 featured = 16 grid items => 2 pages)
        $page1 = $this->get(route('testimonials'))->assertOk();
        $html1 = $page1->getContent();
        $this->assertSame(9, substr_count($html1, 'class="review-card"'));
        $page1->assertSee('id="textReviewsPagination"', false)
            ->assertSee('Showing 1–9 of 16 reviews')
            ->assertSee('Featured Story');

        // Page 2 shows remaining 7 grid cards without duplicating Featured Story, preserving query string params
        $page2 = $this->get(route('testimonials', ['page' => 2, 'sort' => 'positive']))->assertOk();
        $html2 = $page2->getContent();
        $this->assertSame(7, substr_count($html2, 'class="review-card"'));
        $page2->assertSee('Showing 10–16 of 16 reviews')
            ->assertDontSee('Featured Story')
            ->assertSee('sort=positive', false);

        // Filtering by product isolates that product's reviews cleanly
        $filtered = $this->get(route('testimonials', ['product_id' => $productB->id]))->assertOk();
        $filtered->assertSee('Beta review #')
            ->assertDontSee('Alpha review #');

        // Negative sort surfaces 3-star reviews first
        $negative = $this->get(route('testimonials', ['sort' => 'negative', 'product_id' => $productA->id]))->assertOk();
        $negative->assertSee('Alpha review #5');
    }

    public function test_testimonials_page_stays_scalable_with_low_query_count_on_large_seeded_dataset(): void
    {
        $category = Category::factory()->create();
        Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'DHA + Brahmi Brain Gummies',
            'slug' => 'dha-brahmi-brain-gummies',
            'is_active' => true,
        ]);
        Product::factory()->create([
            'category_id' => $category->id,
            'name' => 'Winter Shield',
            'slug' => 'winter-shield',
            'is_active' => true,
        ]);

        $this->seed(ProductReviewsSeeder::class);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->get(route('testimonials', ['page' => 2]))->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(9, substr_count($response->getContent(), 'class="review-card"'));
        $this->assertLessThanOrEqual(15, count($queries), 'Testimonials page should use bounded SQL queries regardless of review count.');
        $response->assertDontSee('<nav class="nb-pagination"', false);
        $this->assertStringContainsString('position: static;', file_get_contents(public_path('assets/css/frontendstyle.css')));
    }
}
