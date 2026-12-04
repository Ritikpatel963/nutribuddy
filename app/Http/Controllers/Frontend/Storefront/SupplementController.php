<?php

namespace App\Http\Controllers\Frontend\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Nutrition\DietPlan;
use App\Services\Nutrition\DietChartDisplayService;
use Illuminate\View\View;

class SupplementController extends Controller
{
    public function index(DietChartDisplayService $chartDisplay): View
    {
        $child = request()->user()->children()->latest()->first();
        $plan = $child
            ? DietPlan::whereHas('assessment', fn ($q) => $q->where('child_id', $child->id))
                ->where('status', 'active')
                ->where('review_status', 'approved')
                ->latest()
                ->first()
            : null;

        $products = $chartDisplay->resolveRecommendedSupplements($plan);

        return view('frontend.account.supplements', compact('child', 'products'));
    }
}
