<?php

namespace Tests\Feature;

use Tests\TestCase;

class BroadcastPageTest extends TestCase
{
    public function test_broadcast_page_renders_two_visible_videos_and_a_collapsed_next_pair(): void
    {
        $response = $this->get(route('broadcast'));
        $html = $response->getContent();

        $response->assertOk();
        $response->assertSee('Home', false);
        $response->assertSee('aria-current="page">Broadcast', false);
        $response->assertSee('aria-label="Broadcast video 1"', false);
        $response->assertSee('aria-label="Broadcast video 2"', false);
        $response->assertSee('aria-label="Broadcast video 3"', false);
        $response->assertSee('aria-label="Broadcast video 4"', false);
        $response->assertSee('assets/css/broadcast.css', false);
        $response->assertSee('assets/js/pages/broadcast.js', false);
        $response->assertSee('aria-controls="broadcast-extra-videos"', false);
        $response->assertSee('aria-expanded="false"', false);
        $response->assertSee('id="broadcast-extra-videos" class="broadcast-video-grid" hidden', false);
        $response->assertSee('>View More</button>', false);
        $this->assertSame(2, substr_count($html, 'src="https://www.youtube.com/embed/H326D6aLYTQ"'));
        $this->assertSame(2, substr_count($html, 'src="https://www.youtube.com/embed/2N7gqene98I"'));
    }

    public function test_product_promo_banner_contains_image_and_links_to_broadcast_and_diet_chart(): void
    {
        $productView = file_get_contents(resource_path('views/frontend/storefront/products/show.blade.php'));
        $productCss = file_get_contents(public_path('assets/css/product.css'));

        $this->assertStringContainsString('class="pdp-promo-banner-img"', $productView);
        $this->assertStringContainsString('class="pdp-promo-banner-media"', $productView);
        $this->assertStringContainsString("route('broadcast')", $productView);
        $this->assertStringContainsString("route('diet_chart')", $productView);
        $this->assertStringContainsString('>Podcast</a>', $productView);
        $this->assertMatchesRegularExpression(
            '/\.pdp-promo-banner-wrap \{[^}]*max-width: 1248px;/s',
            $productCss
        );
        $this->assertMatchesRegularExpression(
            '/\.pdp-promo-banner-media \{[^}]*max-height: 480px;[^}]*aspect-ratio: 2\.6 \/ 1;/s',
            $productCss
        );
        $this->assertMatchesRegularExpression(
            '/\.pdp-promo-banner-img \{[^}]*object-fit: cover;/s',
            $productCss
        );
        $this->assertStringContainsString('linear-gradient(110deg, #ff428e, #8a3df0)', $productCss);
        $this->assertStringContainsString('background: #64289b;', $productCss);
    }
}
