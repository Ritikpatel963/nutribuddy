<?php

namespace App\Http\Controllers\Frontend\Nutrition;

use App\Http\Controllers\Controller;
use App\Models\Nutrition\Child;
use App\Services\Nutrition\DietChartDisplayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class DietChartDownloadController extends Controller
{
    public function __construct(private readonly DietChartDisplayService $chartDisplay) {}

    public function downloadPdf(Request $request, Child $child)
    {
        $child = $request->user()->children()->findOrFail($child->id);

        try {
            $this->chartDisplay->authorizeChildAccess($child);
            $dietPlan = \App\Models\Nutrition\DietPlan::query()
                ->whereHas('assessment', fn ($q) => $q->where('child_id', $child->id))
                ->where('status', 'active')
                ->where('review_status', 'approved')
                ->latest()
                ->first();
            $assessment = $dietPlan?->assessment ?: $child->assessments()->latest()->orderByDesc('id')->first();

            if (! $dietPlan) {
                return redirect()->back()->with('error', 'No approved diet plan found to download.');
            }

            $formattedPlan = $this->chartDisplay->formatPlan($dietPlan, $assessment);
            $planData = $dietPlan->plan_data;
            if (is_string($planData)) {
                $planData = json_decode($planData, true) ?? [];
            }
            $rawGaps = $planData['nutrient_gaps'] ?? ($planData['daily_gaps'] ?? []);
            $nutrientGaps = DietChartDisplayService::summarizeGaps($rawGaps);
            $clinicalTips = $this->chartDisplay->getClinicalTips($assessment, $nutrientGaps);

            $weekLock = $this->chartDisplay->getWeekLockState($dietPlan);
            $maxUnlockedWeek = $weekLock['max_unlocked_week'];
            $weekUnlockDates = $weekLock['week_unlock_dates'];

            $dayIndexParam = $request->has('day_index') && $request->query('day_index') !== ''
                ? (int) $request->query('day_index')
                : null;
            $weekParam = $request->has('week') && $request->query('week') !== ''
                ? (int) $request->query('week')
                : null;

            $safeChildSlug = \Illuminate\Support\Str::slug((string) $child->name) ?: 'child-'.$child->id;
            $downloadTitle = "NutriBuddy-Diet-Plan-{$safeChildSlug}";

            if ($dayIndexParam !== null) {
                $matchedDay = collect($formattedPlan)->firstWhere('index', $dayIndexParam);
                if (! $matchedDay) {
                    return redirect()->back()->with('error', 'Requested day was not found in this diet plan.');
                }
                $requestedWeek = $matchedDay
                    ? (int) ($matchedDay['week'] ?? (intdiv($dayIndexParam, 7) + 1))
                    : (intdiv(max(0, $dayIndexParam), 7) + 1);
                if ($requestedWeek > $maxUnlockedWeek) {
                    $unlockLabel = isset($weekUnlockDates[$requestedWeek])
                        ? $weekUnlockDates[$requestedWeek]->format('d M Y')
                        : 'its scheduled date';

                    return redirect()->back()->with('error', "Week {$requestedWeek} is locked until {$unlockLabel}.");
                }
                if ($matchedDay) {
                    $formattedPlan = [$matchedDay];
                    $dayLabel = preg_replace('/[^A-Za-z0-9_-]/', '', str_replace(' ', '-', $matchedDay['label'] ?? 'Day'));
                    $dateStr = \Illuminate\Support\Carbon::parse($matchedDay['date'])->format('d-M');
                    $downloadTitle .= "-Day-" . ($dayIndexParam + 1) . "-{$dayLabel}-{$dateStr}";
                }
            } elseif ($weekParam !== null) {
                if ($weekParam > $maxUnlockedWeek) {
                    $unlockLabel = isset($weekUnlockDates[$weekParam])
                        ? $weekUnlockDates[$weekParam]->format('d M Y')
                        : 'its scheduled date';

                    return redirect()->back()->with('error', "Week {$weekParam} is locked until {$unlockLabel}.");
                }
                $filtered = array_values(array_filter($formattedPlan, fn ($d) => ($d['week'] ?? 1) === $weekParam));
                if (! empty($filtered)) {
                    $formattedPlan = $filtered;
                    $downloadTitle .= "-Week-{$weekParam}";
                }
            } else {
                $formattedPlan = array_values(array_filter($formattedPlan, fn ($d) => ($d['week'] ?? 1) <= $maxUnlockedWeek));
                if ($maxUnlockedWeek < $weekLock['total_weeks']) {
                    $downloadTitle .= $maxUnlockedWeek === 1 ? '-Week-1' : "-Week-1-to-{$maxUnlockedWeek}";
                } else {
                    $downloadTitle .= '-Full-Plan';
                }
            }

            app(\App\Services\Nutrition\NutritionAccessService::class)->logAccess(
                'downloaded_diet_chart_pdf',
                'DietPlan',
                $dietPlan->id,
                $child->id,
                $child->user_id,
                ['day_index' => $dayIndexParam, 'week' => $weekParam],
                $request->user(),
                'web'
            );

            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.diet-chart', [
                'child'         => $child,
                'assessment'    => $assessment,
                'dietPlan'      => $dietPlan,
                'formattedPlan' => $formattedPlan,
                'nutrientGaps'  => $nutrientGaps,
                'clinicalTips'  => $clinicalTips,
                'isSingleDay'   => count($formattedPlan) === 1,
            ])->setPaper('a4', 'portrait');

            return $pdf->download("{$downloadTitle}.pdf");
        } catch (\Exception $e) {
            Log::error('PDF Download Error: '.$e->getMessage());

            return redirect()->back()->with('error', 'Unable to download PDF right now. Please try again later.');
        }
    }
}
