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

    /** @return array{lead: NutritionLead, assessment: ?\App\Models\Nutrition\ChildAssessment, dietPlan: ?DietPlan, foodsByMeal: \Illuminate\Support\Collection, mealsByDay: \Illuminate\Support\Collection, weekMealsByDay: \Illuminate\Support\Collection, slotFoodOptions: array<string, list<array{id:int,name:string}>>, currentWeek: int, totalWeeks: int, totalDays: int, products: \Illuminate\Support\Collection, totalActiveProducts: int} */
    public function buildReviewData(NutritionLead $lead, ?int $requestedWeek = null): array
    {
        $lead->load(['customer', 'child', 'subscription.subscriptionPlan']);
        $assessment = $lead->child?->assessments()
            ->with(['answers.question', 'clinicalFlags'])
            ->latest('created_at')
            ->latest('id')
            ->first();
        $dietPlan = $assessment?->dietPlans()
            ->with(['meals.items.food:id,dish_name'])
            ->latest('created_at')
            ->latest('id')
            ->first();
        if (! $dietPlan && $lead->child_id) {
            $dietPlan = DietPlan::whereHas('assessment', fn ($q) => $q->where('child_id', $lead->child_id))
                ->with(['assessment.answers.question', 'assessment.clinicalFlags', 'meals.items.food:id,dish_name'])
                ->latest('created_at')
                ->latest('id')
                ->first();
        }
        $latestCheckIn = $lead->child?->checkIns()->latest('created_at')->latest('id')->first();
        $foodsByMeal = collect();
        $foodsBySlot = collect();
        $slotFoodOptions = [];
        $mealsByDay = collect();

        if ($dietPlan) {
            $assessment = $dietPlan->assessment;
            $eligibleFoods = $this->foodFilters->getEligibleFoodOptions($assessment);
            $uniqueSlots = $dietPlan->meals->pluck('meal_slot')->unique()->values();
            $foodsBySlot = $uniqueSlots->mapWithKeys(
                fn ($slot) => [$slot => $this->foodFilters->forSlot($eligibleFoods, (string) $slot)]
            );
            $slotFoodOptions = $foodsBySlot->map(
                fn ($slotFoods) => $slotFoods->map(fn ($food) => [
                    'id' => (int) $food->id,
                    'name' => (string) $food->dish_name,
                ])->values()->all()
            )->all();
            $foodsByMeal = $dietPlan->meals->mapWithKeys(
                fn ($meal) => [$meal->id => $foodsBySlot->get($meal->meal_slot, collect())]
            );
            $slotsPerDay = match ($assessment->meal_pattern) {
                '3 meals' => 3,
                '2 + snacks' => 4,
                default => 5,
            };
            $mealsByDay = $this->groupMealsByDay($dietPlan, $slotsPerDay);
        }

        $totalDays = $mealsByDay->count();
        $totalWeeks = max(1, (int) ceil($totalDays / 7));
        $currentWeek = max(1, min($totalWeeks, (int) ($requestedWeek ?: 1)));
        $weekMealsByDay = $mealsByDay->slice(($currentWeek - 1) * 7, 7);

        $profile = $dietPlan?->plan_data['child_profile'] ?? [];
        $allergies = $profile['allergies'] ?? $assessment?->allergies ?? [];
        $allergies = is_array($allergies) ? $allergies : [$allergies];
        $clinicalFlags = $assessment?->clinicalFlags ?? collect();

        $selectedProductIds = array_values(array_unique(array_filter(array_map(
            'intval',
            $dietPlan?->plan_data['supplement_product_ids'] ?? []
        ))));
        $totalActiveProducts = $dietPlan ? Product::where('is_active', true)->count() : 0;
        $products = collect();
        if ($dietPlan) {
            $selectedProducts = $selectedProductIds !== []
                ? Product::select(['id', 'name', 'dosage', 'routine'])
                    ->with('variants:id,product_id,name,attributes')
                    ->where('is_active', true)
                    ->whereIn('id', $selectedProductIds)
                    ->orderBy('name')
                    ->get()
                : collect();
            $remainingLimit = max(0, 24 - $selectedProducts->count());
            $otherProducts = $remainingLimit > 0
                ? Product::select(['id', 'name', 'dosage', 'routine'])
                    ->with('variants:id,product_id,name,attributes')
                    ->where('is_active', true)
                    ->when($selectedProductIds !== [], fn ($q) => $q->whereNotIn('id', $selectedProductIds))
                    ->orderBy('name')
                    ->limit($remainingLimit)
                    ->get()
                : collect();
            $products = $selectedProducts->concat($otherProducts)->values();
        }

        return [
            'lead' => $lead,
            'assessment' => $assessment,
            'dietPlan' => $dietPlan,
            'foodsByMeal' => $foodsByMeal,
            'mealsByDay' => $mealsByDay,
            'weekMealsByDay' => $weekMealsByDay,
            'slotFoodOptions' => $slotFoodOptions,
            'currentWeek' => $currentWeek,
            'totalWeeks' => $totalWeeks,
            'totalDays' => $totalDays,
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
            'products' => $products,
            'totalActiveProducts' => $totalActiveProducts,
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
        $submittedFoods = is_array($data['foods'] ?? null) ? $data['foods'] : [];
        if ($submittedFoods === [] && ! array_key_exists('supplement_product_ids', $data)) {
            return false;
        }

        $eligibleFoods = $this->foodFilters->getEligibleFoodOptions($dietPlan->assessment);
        $meals = $dietPlan->meals->keyBy('id');
        $selectedFoods = [];

        foreach ($submittedFoods as $mealId => $foodId) {
            $meal = $meals->get((int) $mealId);
            if (! $meal) {
                continue;
            }

            if (! $foodId || ! $this->foodFilters->forSlot($eligibleFoods, $meal->meal_slot)->contains('id', (int) $foodId)) {
                return false;
            }
            $selectedFoods[(int) $mealId] = (int) $foodId;
        }

        if ($submittedFoods !== [] && $selectedFoods === []) {
            return false;
        }

        DB::transaction(function () use ($dietPlan, $data, $meals, $selectedFoods): void {
            foreach ($selectedFoods as $mealId => $foodId) {
                $firstItem = $meals->get($mealId)?->items()->orderBy('id')->first();
                if ($firstItem && (int) $firstItem->food_id !== $foodId) {
                    $firstItem->update(['food_id' => $foodId]);
                }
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