<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IngredientShowcaseContentTest extends TestCase
{
    use RefreshDatabase;

    public function test_homepage_showcase_uses_algal_dha_and_shankhapushpi(): void
    {
        $this->assertFileExists(public_path('img/Algal.png'));
        $this->assertFileExists(public_path('img/Shankhapushpi.png'));

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<img class="image-big" src="img/Algal.png" alt="Algal DHA"', false)
            ->assertSee('<h3 class="ing-name">Algal DHA</h3>', false)
            ->assertDontSee('<h3 class="ing-name">Ashwagandha</h3>', false)
            ->assertSee('<button class="itab" data-ing="4"> <img src="img/Shankhapushpi.png" alt=""> Shankhapushpi</button>', false)
            ->assertSee('<img class="image-big" src="img/Shankhapushpi.png" alt="Shankhapushpi">', false)
            ->assertSee('<h3 class="ing-name">Shankhapushpi</h3>', false)
            ->assertDontSee('<h3 class="ing-name">Flaxseed Oil</h3>', false)
            ->assertSee('data-ing="7"', false)
            ->assertSee('img/mulethi.webp', false)
            ->assertSee('<h3 class="ing-name">Mulethi</h3>', false)
            ->assertSee('data-ing="8"', false)
            ->assertSee('img/veggi.jpeg', false)
            ->assertSee('<h3 class="ing-name">Vegetable Extract</h3>', false);
    }

    public function test_ingredients_page_view_uses_algal_dha_and_shankhapushpi(): void
    {
        $this->assertFileExists(public_path('img/Algal.png'));

        $view = file_get_contents(resource_path('views/frontend/storefront/pages/ingredients.blade.php'));

        $this->assertIsString($view);
        $this->assertStringContainsString('src="img/Algal.png" alt="Algal DHA"', $view);
        $this->assertStringContainsString('<h3 class="ing-name">Algal DHA</h3>', $view);
        $this->assertStringNotContainsString('<h3 class="ing-name">Ashwagandha</h3>', $view);
        $this->assertStringContainsString('data-ing="4"> <img src="img/Shankhapushpi.png"', $view);
        $this->assertStringContainsString('src="img/Shankhapushpi.png" alt="Shankhapushpi"', $view);
        $this->assertStringContainsString('<h3 class="ing-name">Shankhapushpi</h3>', $view);
        $this->assertStringNotContainsString('<h3 class="ing-name">Flaxseed Oil</h3>', $view);
    }
}
