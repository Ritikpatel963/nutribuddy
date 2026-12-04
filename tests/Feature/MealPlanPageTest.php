<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class MealPlanPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_meal_plan_page_and_sidebar_entry_are_removed(): void
    {
        $this->assertFalse(Route::has('meal-plan'));
        $this->assertFalse(Route::has('legacy.meal-plan'));

        $parent = User::factory()->create();

        $this->actingAs($parent)->get('/user/pages/meal-plan')->assertNotFound();
        $this->actingAs($parent)->get('/meal-plan')->assertNotFound();

        $dashboardHtml = $this->actingAs($parent)->get(route('userdashboard'))->assertOk()->getContent();
        $this->assertStringNotContainsString('/meal-plan', $dashboardHtml);
        $this->assertStringNotContainsString('Meal Plan', $dashboardHtml);
    }
}
