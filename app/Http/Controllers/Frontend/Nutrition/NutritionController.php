<?php

namespace App\Http\Controllers\Frontend\Nutrition;

use App\Http\Controllers\Controller;
use App\Models\Nutrition\Child;
use App\Services\Nutrition\NutritionPageService;
use App\Services\Nutrition\PostPaymentChartService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class NutritionController extends Controller
{
    public function nutrition(Request $request, NutritionPageService $nutritionPages, ?Child $child = null)
    {
        $childId = $child
            ? $request->user()->children()->findOrFail($child->id)->id
            : $request->query('child_id');

        try {
            $page = $nutritionPages->build((int) $request->user()->id, $childId);

            if (! $page['child'] || ! $page['assessment'] || ! $page['dietPlan']) {
                return view('pages.user-panel.nutrition', $page['viewData']);
            }

            return view('pages.user-panel.nutrition_backup', $page['viewData']);
        } catch (\Exception $exception) {
            Log::error('Nutrition Error: '.$exception->getMessage());

            return view('pages.user-panel.nutrition');
        }
    }

    /**
     * Generate a pending-review diet chart for a user's child that already has
     * a usable subscription and a matching completed questionnaire assessment.
     */
    public function generate(
        Request $request,
        NutritionPageService $nutritionPages,
        PostPaymentChartService $postPaymentCharts
    ): JsonResponse {
        $childId = $request->input('child_id');
        $child = $childId
            ? $request->user()->children()->findOrFail($childId)
            : $request->user()->children()->latest()->first();

        if (! $child) {
            return response()->json(['success' => false, 'message' => 'Child profile not found.'], 422);
        }

        $subscription = $nutritionPages->activeSubscriptionFor((int) $request->user()->id, $child);
        if (! $subscription) {
            return response()->json([
                'success' => false,
                'message' => 'Please purchase a diet plan before generating a diet chart.',
                'redirect' => route('diet_chart'),
            ], 403);
        }

        $ready = $postPaymentCharts->generateIfReady($subscription);
        if (! $ready) {
            $planSlug = (string) ($subscription->subscriptionPlan?->slug ?? 'basic');

            return response()->json([
                'success' => false,
                'message' => 'Please complete your child health questionnaire first.',
                'redirect' => route('frontend.nutrition.questionnaire.child', $child->id) . '?plan=' . urlencode($planSlug),
            ], 422);
        }

        $assessment = $child->assessments()->latest('id')->first();
        $dietPlan = $assessment?->dietPlans()->latest('id')->first();

        return response()->json([
            'success' => (bool) $dietPlan,
            'review_status' => $dietPlan?->review_status ?? 'pending_review',
            'approved' => $dietPlan && $dietPlan->status === 'active' && $dietPlan->review_status === 'approved',
            'message' => $dietPlan
                ? 'Diet chart generated and sent for nutritionist review.'
                : 'Unable to generate diet chart right now. Please try again.',
        ], $dietPlan ? 200 : 500);
    }
}
