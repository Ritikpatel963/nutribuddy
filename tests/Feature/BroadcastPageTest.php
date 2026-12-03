<?php

namespace Tests\Feature;

use Tests\TestCase;

class BroadcastPageTest extends TestCase
{
    public function test_broadcast_page_renders_only_the_first_home_banner(): void
    {
        $response = $this->get(route('broadcast'));
        $html = $response->getContent();

        $response->assertOk();
        $response->assertSee('THE NUTRI BUDDY PODCAST', false);
        $response->assertSee('Expert Conversations', false);
        $response->assertSee('Healthier Kids', false);
        $response->assertSee('Watch Latest Episode', false);
        $response->assertSee('Explore All Episodes', false);
        $response->assertSee('img/podcast.png', false);
        $response->assertDontSee('img/02.png', false);
        $response->assertSee('broadcast-hero', false);
        $response->assertSee('.broadcast-hero .benefit-card', false);
        $response->assertSee('broadcast-hero-trust-bar', false);
        $response->assertSee('Sleep &amp; Daily Routine', false);
        $response->assertDontSee('Big Dreams Begin', false);
        $response->assertDontSee('Grandma Kadha', false);
        $response->assertDontSee('Daily Multivitamin', false);
        $response->assertDontSee('broadcast-video-card', false);
        $response->assertSee('nb-episode-section', false);
        $response->assertSee('FEATURED CONVERSATION', false);
        $response->assertSee('Latest <span class="nb-episode-heading-accent">Episode</span>', false);
        $response->assertSee('Is Your Child Really a Picky Eater?', false);
        $response->assertSee('Dr. Seema Jani', false);
        $response->assertSee('Khushali Dodiya', false);
        $response->assertSee('https://www.youtube.com/embed/2N7gqene98I?rel=0', false);
        $response->assertSee('https://www.youtube.com/embed/H326D6aLYTQ?rel=0', false);
        $this->assertSame(8, substr_count($html, '<iframe'));
        $response->assertSee('assets/js/pages/broadcast.js', false);
        $response->assertSee('nb-topics-section', false);
        $response->assertSee('PODCAST TOPICS', false);
        $response->assertSee('Topics We <span class="nb-topics-heading-accent">Cover</span>', false);
        $response->assertSee('Seasonal Care', false);
        $response->assertSee('Parenting', false);
        $response->assertSee('If You Want Us to Discuss or Ask Any Question with an Expert,', false);
        $response->assertSee('Let Us Know!', false);
        $response->assertSee('data-nb-podcast-question-form', false);
        $response->assertSee('nb-library-section', false);
        $response->assertSee('PODCAST LIBRARY', false);
        $response->assertSee('Conversations <span class="nb-library-heading-accent">Worth Your Time</span>', false);
        $response->assertSee('The Perfect Plate Pressure: Is It Helping or Hurting?', false);
        $response->assertSee('Phone While Eating? 3 Effects on Your Child', false);
        $response->assertSee('Dr. Ankita Kothari', false);
        $response->assertSee('data-nb-library-view-all', false);
        $response->assertSee('nb-shorts-section', false);
        $response->assertSee('NUTRI BUDDY SHORTS', false);
        $response->assertSee('Quick Answers to Everyday <span class="nb-shorts-heading-accent">Parenting Questions</span>', false);
        $response->assertDontSee('nb-short-caption', false);
        $response->assertSee('View All Shorts', false);
        $response->assertSee('nb-experts-section', false);
        $response->assertSee('EXPERT THOUGHTS', false);
        $response->assertSee('A Few Thoughtful Words <span class="nb-experts-heading-accent">From Our Experts</span>', false);
        $response->assertSee('Pediatric Nutritionist', false);
        $response->assertSee('Child Development Expert', false);
        $response->assertSee('consistency and balance.', false);
        $response->assertSee('nb-guest-section', false);
        $response->assertSee('Be a Guest on the', false);
        $response->assertSee('Nutri Buddy Podcast', false);
        $response->assertSee('Share Your', false);
        $response->assertSee('Reach', false);
        $response->assertSee('Create', false);
        $response->assertSee('data-nb-guest-form', false);
        $response->assertSee('Apply to Be a Guest', false);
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

    public function test_navbar_contains_podcast_link_for_desktop_and_mobile(): void
    {
        $headerView = file_get_contents(resource_path('views/partials/header.blade.php'));

        $this->assertIsString($headerView);
        $this->assertSame(2, substr_count($headerView, '<a href="{{ route(\'broadcast\') }}">Podcast</a>'));
    }
}
