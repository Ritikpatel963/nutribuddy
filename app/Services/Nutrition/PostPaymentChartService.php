<?php

namespace App\Services\Nutrition;

use App\Models\DietSubscription;
use App\Models\Nutrition\ChildAssessment;
use App\Models\Nutrition\DietPlan;
use App\Support\PlanAccess;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Generates the diet chart (and updates the nutrition lead) once the child's
 * latest assessment covers the purchased plan level.
 *
 * Idempotent: if a chart already exists for the assessment it is a no-op.
 */
class PostPaymentChartService
{
    public function __construct(
        private readonly DietChartGeneratorService $generator,
        private readonly NutritionLeadService $leads,
    ) {}

    /**
     * Try to generate the chart for the child tied to $subscription.
     *
     * Returns true  when the chart was generated (or already existed).
     * Returns false when the assessment still does not cover the plan — caller
     *               must redirect the user to the questionnaire again.
     */
    public function generateIfReady(DietSubscription $subscription): bool
    {
        // Ensure the lead exists (idempotent).
        $lead = $this->leads->createForSubscription($subscription);

        $planSlug   = $subscription->subscriptionPlan?->slug;
        // Use latest('id') as tiebreaker when multiple assessments share the same created_at
        // (common in tests and possible in production for rapid re-submits).
        $assessment = $subscription->child?->assessments()->latest('id')->first();

        // Assessment does not cover the purchased plan yet.
        if (! PlanAccess::assessmentCoversPlan($assessment?->model_level, $planSlug)) {
            return false;
        }

        // Already generated — honour the one-chart-per-assessment rule.
        if (! $assessment || $assessment->dietPlans()->exists()) {
            return true;
        }

        // Archive older unreviewed plans on previous assessments so repeated check-ins do not stack stale pending charts.
        if ($subscription->child_id) {
            DietPlan::query()
                ->whereHas('assessment', fn ($q) => $q->where('child_id', $subscription->child_id))
                ->where('child_assessment_id', '!=', $assessment->id)
                ->where('review_status', '!=', 'approved')
                ->where('status', '!=', 'archived')
                ->update(['status' => 'archived']);
        }

        $answers = $this->loadAssessmentAnswers($assessment);
        if ($planSlug) {
            $answers['_plan_slug'] = $planSlug;
        }

        try {
            $result = $this->generator->generateDietChart($assessment, $answers);
            if (! ($result['success'] ?? false)) {
                throw new \RuntimeException($result['message'] ?? 'Diet chart generation failed.');
            }
            $lead->update(['status' => 'awaiting_review', 'completed_at' => null]);
        } catch (\Throwable $e) {
            Log::error('PostPaymentChartService: chart generation failed.', [
                'subscription_id' => $subscription->id,
                'exception'       => $e,
            ]);
        }

        return true;
    }

    /**
     * Generate the next monthly diet chart when an active paid subscription's
     * previous monthly schedule has ended (or ends within 1 day).
     */
    public function generateNextMonthlyChartIfDue(DietSubscription $subscription): ?DietPlan
    {
        if ($subscription->payment_status !== 'paid') {
            return null;
        }

        $isActive = $subscription->status === 'active'
            && ($subscription->expires_at === null || $subscription->expires_at->gt(now()));
        if (! $isActive && ! $subscription->isCancelledWithRemainingPaidTerm()) {
            return null;
        }

        $planSlug = $subscription->subscriptionPlan?->slug;
        if (PlanAccess::rank($planSlug) < PlanAccess::RANK['plus']) {
            return null;
        }

        $child = $subscription->child;
        $assessment = $child?->assessments()->latest('id')->first();
        if (! $child || ! $assessment || ! PlanAccess::assessmentCoversPlan($assessment->model_level, $planSlug)) {
            return null;
        }

        if (! $assessment->dietPlans()->exists()) {
            $this->generateIfReady($subscription);

            return $assessment->dietPlans()->latest('id')->first();
        }

        $latestPlan = DietPlan::query()
            ->whereHas('assessment', fn ($q) => $q->where('child_id', $child->id))
            ->latest('id')
            ->first();

        if (! $latestPlan) {
            $this->generateIfReady($subscription);

            return $assessment->dietPlans()->latest('id')->first();
        }

        if ($latestPlan->review_status !== 'approved') {
            return null;
        }

        $planData = is_string($latestPlan->plan_data)
            ? (json_decode($latestPlan->plan_data, true) ?? [])
            : ($latestPlan->plan_data ?? []);

        $startDate = isset($planData['schedule']['start_date'])
            ? Carbon::parse((string) $planData['schedule']['start_date'])->startOfDay()
            : Carbon::parse($latestPlan->created_at)->startOfDay();
        $days = max(1, (int) ($planData['schedule']['days'] ?? PlanAccess::planDays($planSlug, $startDate)));
        $cycleEnd = $startDate->copy()->addDays($days);
        $today = now()->startOfDay();

        if ($cycleEnd->gt($today->copy()->addDay())) {
            return null;
        }
        if ($subscription->expires_at !== null && $subscription->expires_at->lte($cycleEnd)) {
            return null;
        }

        $nextStart = $cycleEnd->greaterThan($today) ? $cycleEnd : $today;
        $answers = $this->loadAssessmentAnswers($assessment);
        $answers['_start_date'] = $nextStart->toDateString();
        $answers['_plan_slug'] = $planSlug;

        $lead = $this->leads->createForSubscription($subscription);

        try {
            $result = $this->generator->generateDietChart($assessment, $answers);
            if (! ($result['success'] ?? false) || empty($result['diet_plan_id'])) {
                throw new \RuntimeException($result['message'] ?? 'Monthly rollover diet chart generation failed.');
            }
            $lead->update(['status' => 'awaiting_review', 'completed_at' => null]);

            return DietPlan::find($result['diet_plan_id']);
        } catch (\Throwable $e) {
            Log::error('PostPaymentChartService: monthly rollover chart generation failed.', [
                'subscription_id' => $subscription->id,
                'child_id' => $child->id,
                'exception' => $e,
            ]);

            return null;
        }
    }

    /**
     * @return array<int|string, mixed>
     */
    private function loadAssessmentAnswers(ChildAssessment $assessment): array
    {
        return $assessment->answers()
            ->pluck('answer_value', 'question_id')
            ->map(function ($v) {
                if (! is_string($v)) {
                    return $v;
                }
                $decoded = json_decode($v, true);

                return json_last_error() === JSON_ERROR_NONE ? $decoded : $v;
            })
            ->all();
    }
}
