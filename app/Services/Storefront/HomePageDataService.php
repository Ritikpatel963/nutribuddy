<?php

namespace App\Services\Storefront;

use App\Models\Ingredient;
use App\Models\Nutrition\QuestionnaireQuestion;
use App\Models\Product;
use App\Models\SubscriptionPlan;
use App\Support\StorefrontCache;
use Illuminate\Support\Facades\Cache;

class HomePageDataService
{
    /** @return array{featuredProducts: \Illuminate\Support\Collection, featuredIngredients: \Illuminate\Support\Collection, basicDietQuestions: \Illuminate\Support\Collection, dietPlans: \Illuminate\Support\Collection} */
    public function get(): array
    {
        return Cache::remember(StorefrontCache::HOME_PAGE_DATA, now()->addMinutes(5), function (): array {
            $featuredProducts = collect();
            try {
                $featuredProducts = Product::where('is_active', true)
                    ->where(function ($query) {
                        $query->where('is_combo', false)->orWhereNull('is_combo');
                    })
                    ->with(['primaryImage', 'category', 'images', 'taxRate', 'variants.inventory', 'variants.product.taxRate'])
                    ->withCount(['reviews' => fn ($query) => $query->where('is_active', true)])
                    ->withAvg(['reviews' => fn ($query) => $query->where('is_active', true)], 'rating')
                    ->latest()
                    ->limit(3)
                    ->get();
            } catch (\Throwable) {
                $featuredProducts = collect();
            }

            $featuredIngredients = collect();
            try {
                $featuredIngredients = Ingredient::where('is_active', true)
                    ->where('is_featured', true)
                    ->with('benefits')
                    ->orderBy('sort_order')
                    ->get();
            } catch (\Throwable) {
                $featuredIngredients = collect();
            }

            $basicDietQuestions = QuestionnaireQuestion::query()
                ->where('model', '1 Basic')
                ->orderBy('sort_order')
                ->get(['id', 'section', 'question', 'answer_type', 'options_scale', 'only_ask_if', 'is_optional']);
            $dietPlans = SubscriptionPlan::query()
                ->where('is_active', true)
                ->orderBy('id')
                ->get(['id', 'name', 'slug', 'level', 'monthly_price', 'quarterly_price', 'annual_price', 'features']);

            return compact('featuredProducts', 'featuredIngredients', 'basicDietQuestions', 'dietPlans');
        });
    }
}
