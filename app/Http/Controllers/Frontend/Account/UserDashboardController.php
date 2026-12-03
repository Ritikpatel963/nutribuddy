<?php

namespace App\Http\Controllers\Frontend\Account;

use App\Http\Controllers\Controller;
use App\Models\DietSubscription;
use App\Models\Nutrition\DietPlan;
use App\Models\ProductSubscription;
use Illuminate\View\View;

class UserDashboardController extends Controller
{
    public function index(): View
    {
        $user = auth()->user();
        $recentReviews = $user->reviews()
            ->with('product.primaryImage')
            ->latest()
            ->limit(2)
            ->get();
        $reviewCount = $user->reviews()->count();

        $dashboardChild = $user->children()->latest()->first();
        $dashboardAssessment = $dashboardChild?->assessments()->latest()->first();
        $dashboardDietPlan = $dashboardChild
            ? DietPlan::whereHas('assessment', fn ($query) => $query->where('child_id', $dashboardChild->id))
                ->where('status', 'active')
                ->where('review_status', 'approved')
                ->latest()
                ->first()
            : null;
        $dashboardLatestPlan = $dashboardDietPlan ?: ($dashboardChild
            ? DietPlan::whereHas('assessment', fn ($query) => $query->where('child_id', $dashboardChild->id))
                ->latest()
                ->first()
            : null);
        $dashboardDietSubscription = $dashboardChild
            ? DietSubscription::with('subscriptionPlan')
                ->where('child_id', $dashboardChild->id)
                ->where('payment_status', 'paid')
                ->latest()
                ->first()
            : null;

        $activeProductSubscriptionsCount = ProductSubscription::where('user_id', $user->id)
            ->where('status', 'ACTIVE')
            ->count();
        $featuredProductSubscription = ProductSubscription::with([
            'product.primaryImage',
            'product.images',
            'variant',
            'plan',
        ])
            ->where('user_id', $user->id)
            ->orderByRaw("CASE WHEN UPPER(status) = 'ACTIVE' THEN 0 ELSE 1 END")
            ->latest('id')
            ->first();

        return view('frontend.account.dashboard', compact(
            'recentReviews',
            'reviewCount',
            'dashboardChild',
            'dashboardAssessment',
            'dashboardDietPlan',
            'dashboardLatestPlan',
            'dashboardDietSubscription',
            'activeProductSubscriptionsCount',
            'featuredProductSubscription'
        ));
    }
}
