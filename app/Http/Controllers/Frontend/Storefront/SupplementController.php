<?php

namespace App\Http\Controllers\Frontend\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Nutrition\DietPlan;
use App\Services\Nutrition\DietChartDisplayService;
use App\Services\Nutrition\NutritionPageService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SupplementController extends Controller
{
    public function index(Request $request, DietChartDisplayService $chartDisplay, NutritionPageService $nutritionPages): View
    {
        $selection = $nutritionPages->resolveChildSelection((int) $request->user()->id, $request->query('child_id'));
        $children = $selection['children'];
        $childPlanStatuses = $selection['statuses'];
        $child = $selection['child'] ?? $children->first();
        $plan = $child
            ? DietPlan::whereHas('assessment', fn ($q) => $q->where('child_id', $child->id))
                ->where('status', 'active')
                ->where('review_status', 'approved')
                ->latest('id')
                ->first()
            : null;

        $products = $chartDisplay->resolveRecommendedSupplements($plan);

        return view('frontend.account.supplements', compact('child', 'children', 'childPlanStatuses', 'products'));
    }
}
