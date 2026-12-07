<?php

namespace App\Services\Nutrition;

use App\Models\Nutrition\ChildAssessment;
use App\Models\Nutrition\DietPlan;
use App\Models\NutritionLead;
use App\Models\Product;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Handles the nutritionist review queue's chart preparation and state changes.
 */
class NutritionLeadReviewService
{
    /** Questionnaire sheet number of "Cooking oil / medium at home" (sort_order). */
    private const COOKING_MEDIUM_ORDER = 11;

    public function __construct(
        private readonly FoodFilterPipeline $foodFilters,
        private readonly DietChartGeneratorService $chartGenerator,
        private readonly DietLifecycleNotificationService $notifications,
    ) {}

    /** @return array{lead: NutritionLead, assessment: ?\App\Models\Nutrition\ChildAssessment, dietPlan: ?DietPlan, foodsByMeal: \Illuminate\Support\Collection, mealsByDay: \Illuminate\Support\Collection, products: \Illuminate\Support\Collection} */
    public function buildReviewData(NutritionLead $lead): array
    {
        $lead->load(['customer', 'child', 'subscription.subscriptionPlan']);
        $assessment = $lead->child?->assessments()
            ->with(['answers.question', 'clinicalFlags'])
            ->latest('created_at')
            ->latest('id')
            ->first();
        $dietPlan = $assessment?->dietPlans()
            ->with(['meals.items.food'])
            ->latest('created_at')
            ->latest('id')
            ->first();
        if (! $dietPlan && $lead->child_id) {
            $dietPlan = DietPlan::whereHas('assessment', fn ($q) => $q->where('child_id', $lead->child_id))
                ->with(['assessment.answers.question', 'assessment.clinicalFlags', 'meals.items.food'])
                ->latest('created_at')
                ->latest('id')
                ->first();
        }
        $latestCheckIn = $lead->child?->checkIns()->latest('created_at')->latest('id')->first();
        $foodsByMeal = collect();
        $mealsByDay = collect();

        if ($dietPlan) {
            $assessment = $dietPlan->assessment;
            $eligibleFoods = $this->foodFilters->getEligibleFoods($assessment);
            $foodsByMeal = $dietPlan->meals->mapWithKeys(
                fn ($meal) => [$meal->id => $this->foodFilters->forSlot($eligibleFoods, $meal->meal_slot)]
            );
            $slotsPerDay = match ($assessment->meal_pattern) {
                '3 meals' => 3,
                '2 + snacks' => 4,
                default => 5,
            };
            $mealsByDay = $this->groupMealsByDay($dietPlan, $slotsPerDay);
        }

        $profile = $dietPlan?->plan_data['child_profile'] ?? [];
        $allergies = $profile['allergies'] ?? $assessment?->allergies ?? [];
        $allergies = is_array($allergies) ? $allergies : [$allergies];
        $clinicalFlags = $assessment?->clinicalFlags ?? collect();

        return [
            'lead' => $lead,
            'assessment' => $assessment,
            'dietPlan' => $dietPlan,
            'foodsByMeal' => $foodsByMeal,
            'mealsByDay' => $mealsByDay,
            'dietType' => $profile['diet_type'] ?? $assessment?->diet_type ?? 'Not provided',
            'allergies' => $allergies,
            'mealPattern' => $profile['meal_pattern'] ?? $assessment?->meal_pattern ?? 'Not provided',
            'cookingMedium' => $this->firstFilled(
                $profile['cooking_medium'] ?? null,
                $assessment?->cooking_medium,
                $this->answerText($assessment, self::COOKING_MEDIUM_ORDER)
            ) ?? 'Not provided',
            'clinicalFlags' => $clinicalFlags,
            'latestCheckIn' => $latestCheckIn,
            'hasUnavailableMeals' => $foodsByMeal->contains(fn ($eligibleFoods) => $eligibleFoods->isEmpty()),
            'products' => $dietPlan
                ? Product::with('variants')
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get()
                : collect(),
        ];
    }

    /**
     * Group a plan's meals by plan day, labelled with the real date
     * (start_date + day_index), e.g. "Sat, 8 Nov". Plans without day_index
     * (old 7-day plans) fall back to position / slots-per-day, exactly as
     * DietChartDisplayService::formatPlan() does.
     *
     * @return Collection<string, Collection<int, \App\Models\Nutrition\DietPlanMeal>>
     */
    private function groupMealsByDay(DietPlan $dietPlan, int $slotsPerDay): Collection
    {
        $planData = $dietPlan->plan_data;
        $planData = is_array($planData) ? $planData : [];
        $startDate = isset($planData['schedule']['start_date'])
            ? Carbon::parse($planData['schedule']['start_date'])->startOfDay()
            : Carbon::parse($dietPlan->created_at)->startOfDay();

        return $dietPlan->meals->sortBy('sort_order')->values()->groupBy(
            fn ($meal, $position) => $startDate
                ->copy()
                ->addDays((int) ($meal->day_index ?? intdiv($position, $slotsPerDay)))
                ->format('D, j M')
        );
    }

    /** First value that is not null or blank, as trimmed text. */
    private function firstFilled(mixed ...$values): ?string
    {
        foreach ($values as $value) {
            $text = is_array($value) ? implode(', ', $value) : trim((string) $value);
            if ($text !== '') {
                return $text;
            }
        }

        return null;
    }

    /** The stored answer to the question with this sheet number, as text. */
    private function answerText(?ChildAssessment $assessment, int $sortOrder): ?string
    {
        if (! $assessment) {
            return null;
        }

        $assessment->loadMissing('answers.question');
        $answer = $assessment->answers->first(fn ($a) => (int) $a->question?->sort_order === $sortOrder);

        return $answer ? $this->firstFilled($answer->answer_value) : null;
    }

    /** @return array<string, mixed> */
    public function generateChart(NutritionLead $lead): array
    {
        $assessment = $lead->child?->assessments()->latest()->first();
        abort_unless($assessment, 422, 'The questionnaire has not been completed.');
        abort_if($assessment->dietPlans()->exists(), 422, 'A chart already exists for this assessment.');

        $answers = $assessment->answers()
            ->pluck('answer_value', 'question_id')
            ->map(fn ($value) => json_decode($value, true))
            ->all();

        return $this->chartGenerator->generateDietChart($assessment, $answers);
    }

    /**
     * Update meal choices only when every selected food is safe for its slot.
     *
     * @param array{foods: array<int, int>, supplement_product_ids?: array<int, int>} $data
     */
    public function updateDietPlan(DietPlan $dietPlan, array $data): bool
    {
        $eligibleFoods = $this->foodFilters->getEligibleFoods($dietPlan->assessment);
        $meals = $dietPlan->meals;
        $selectedFoods = [];

        foreach ($meals as $meal) {
            $foodId = $data['foods'][$meal->id] ?? null;
            if (! $foodId || ! $this->foodFilters->forSlot($eligibleFoods, $meal->meal_slot)->contains('id', $foodId)) {
                return false;
            }
            $selectedFoods[$meal->id] = $foodId;
        }

        DB::transaction(function () use ($dietPlan, $data, $meals, $selectedFoods): void {
            foreach ($meals as $meal) {
                $meal->items()->update(['food_id' => $selectedFoods[$meal->id]]);
            }

            $planData = $dietPlan->plan_data ?? [];
            if (array_key_exists('supplement_product_ids', $data)) {
                $planData = $this->applySupplementRecommendations($planData, $data);
            }

            $dietPlan->update([
                ...$this->pendingReviewAttributes(),
                'plan_data' => $planData,
            ]);
        });

        return true;
    }

    /** @param array{supplement_product_ids?: array<int, int>, supplement_recommendations?: array<int|string, array<string, mixed>>} $data */
    public function updateRecommendedProducts(DietPlan $dietPlan, array $data): void
    {
        DB::transaction(function () use ($dietPlan, $data): void {
            $planData = $this->applySupplementRecommendations($dietPlan->plan_data ?? [], $data);
            $attributes = $dietPlan->review_status === 'approved'
                ? ['plan_data' => $planData]
                : [...$this->pendingReviewAttributes(), 'plan_data' => $planData];

            $dietPlan->update($attributes);
        });
    }

    /**
     * Persist selected supplement IDs and per-child flavour, dosage, timing, and nutrition notes.
     *
     * @param array<string, mixed> $planData
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function applySupplementRecommendations(array $planData, array $data): array
    {
        $selectedIds = collect($data['supplement_product_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $rawOverrides = is_array($data['supplement_recommendations'] ?? null)
            ? $data['supplement_recommendations']
            : [];

        $recommendations = [];
        foreach ($selectedIds as $id) {
            $entry = is_array($rawOverrides[$id] ?? ($rawOverrides[(string) $id] ?? null))
                ? ($rawOverrides[$id] ?? $rawOverrides[(string) $id])
                : [];
            $flavour = trim((string) ($entry['flavour'] ?? ''));
            $dosage  = trim((string) ($entry['dosage'] ?? ''));
            $routine = trim((string) ($entry['routine'] ?? ''));
            $note    = trim((string) ($entry['note'] ?? ''));

            if ($flavour !== '' || $dosage !== '' || $routine !== '' || $note !== '') {
                $recommendations[$id] = array_filter([
                    'flavour' => $flavour,
                    'dosage'  => $dosage,
                    'routine' => $routine,
                    'note'    => $note,
                ], fn ($v) => $v !== '');
            }
        }

        $planData['supplement_product_ids']     = $selectedIds;
        $planData['supplement_recommendations'] = $recommendations;

        return $planData;
    }

    /** @param array{review_notes?: string|null} $data */
    public function approve(NutritionLead $lead, DietPlan $dietPlan, int $adminId, array $data): void
    {
        DB::transaction(function () use ($lead, $dietPlan, $adminId, $data): void {
            $dietPlan->update([
                'status' => 'active',
                'review_status' => 'approved',
                'reviewed_by' => $adminId,
                'reviewed_at' => now(),
                'review_notes' => $data['review_notes'] ?? null,
            ]);
            $lead->update(['status' => 'completed', 'completed_at' => now()]);
        });

        $this->notifications->chartApproved($lead, $dietPlan);
    }

    /** @return array{status:string,review_status:string,reviewed_by:null,reviewed_at:null,review_notes:null} */
    private function pendingReviewAttributes(): array
    {
        return [
            'status' => 'pending_review',
            'review_status' => 'pending_review',
            'reviewed_by' => null,
            'reviewed_at' => null,
            'review_notes' => null,
        ];
    }
}