@extends('layouts.user-panel')
@section('title', 'Nutrition — NutriBuddy')
@section('panel-page-class', 'panel-nutrition')

@push('styles')
    <link rel="stylesheet" href="{{ asset('assets/css/nutrition.css') }}?v={{ time() }}">
@endpush

@section('panel-content')
<div class="ud-main nutri-flow-bg">
    <div class="page">
        @include('partials.user-child-switcher', [
            'children' => $children ?? collect(),
            'activeChild' => $child ?? null,
            'statuses' => $childPlanStatuses ?? [],
            'routeBuilder' => fn ($option) => route('nutrition.child', $option->id),
        ])

        <!-- STEP 1: NEEDS & GENERATE -->
        <div id="flow-step-1" class="flow-step active">
            @php
                /* ============================================================
                   HEIGHT & WEIGHT — fetch from latest assessment, not child
                   ============================================================ */

                // 1. Prefer the latest assessment's CURRENT measurements
                $measureHeight = null;
                $measureWeight = null;

                if (isset($assessment)) {
                    $measureHeight = $assessment->current_height_cm
                                  ?? $assessment->height_cm
                                  ?? null;
                    $measureWeight = $assessment->current_weight_kg
                                  ?? $assessment->weight_kg
                                  ?? null;
                }

                // 2. Fallback to the child record
                if (!$measureHeight && isset($child->height)) {
                    $measureHeight = $child->height;
                }
                if (!$measureWeight && isset($child->weight)) {
                    $measureWeight = $child->weight;
                }

                // 3. Fallback to latestPlan / childAssessment if provided
                if (!$measureHeight && isset($latestPlan) && $latestPlan) {
                    $measureHeight = $latestPlan->current_height_cm ?? null;
                    $measureWeight = $latestPlan->current_weight_kg ?? null;
                }

                // 4. Final fallback — null
                $currentHeight = $measureHeight;
                $currentWeight = $measureWeight;

                /* ============================================================
                   AGE + GENDER aware healthy range calculation
                   ============================================================ */

                // Get child's age in years (prefer age column, fallback to DOB)
                $childAge = null;
                if (isset($child)) {
                    if (!empty($child->age)) {
                        // age might be a range string like "5-8" or an int
                        if (is_numeric($child->age)) {
                            $childAge = (int) $child->age;
                        } elseif (preg_match('/(\d+)/', $child->age, $m)) {
                            $childAge = (int) $m[1];
                        }
                    } elseif (!empty($child->dob)) {
                        $childAge = \Carbon\Carbon::parse($child->dob)->age;
                    }
                }

                // Gender
                $childGender = strtolower($child->gender ?? 'unisex');

                /* ============================================================
                   WHO-style healthy ranges (approximate but sensible)
                   Values are [min_cm, max_cm] and [min_kg, max_kg]
                   ============================================================ */
                $ageBands = [
                    // [age_min, age_max, height_cm[min,max], weight_kg[min,max]]
                    [0,  2,  [45,  90],  [3,   14]],
                    [3,  5,  [90,  112], [12,  22]],
                    [6,  8,  [112, 130], [18,  32]],
                    [9,  11, [130, 148], [26,  46]],
                    [12, 14, [145, 168], [36,  62]],
                    [15, 18, [155, 178], [45,  75]],
                ];

                $heightMin = 100; $heightMax = 150;
                $weightMin = 15;  $weightMax = 50;

                if ($childAge !== null) {
                    foreach ($ageBands as $band) {
                        if ($childAge >= $band[0] && $childAge <= $band[1]) {
                            $heightMin = $band[2][0];
                            $heightMax = $band[2][1];
                            $weightMin = $band[3][0];
                            $weightMax = $band[3][1];
                            break;
                        }
                    }
                }

                /* ============================================================
                   Compute marker percentages safely
                   ============================================================ */
                $heightRange = max(1, $heightMax - $heightMin);
                $weightRange = max(1, $weightMax - $weightMin);

                $currHpct = 50; // default center
                $currWpct = 50;

                if ($currentHeight !== null && $currentHeight > 0) {
                    $currHpct = (($currentHeight - $heightMin) / $heightRange) * 100;
                    $currHpct = max(3, min(97, $currHpct)); // clamp
                }

                if ($currentWeight !== null && $currentWeight > 0) {
                    $currWpct = (($currentWeight - $weightMin) / $weightRange) * 100;
                    $currWpct = max(3, min(97, $currWpct));
                }

                /* ============================================================
                   Status badge logic
                   ============================================================ */
                $heightStatus = ($currentHeight !== null && $currentHeight > 0) ? 'On track ✓' : 'Not provided';
                $heightStatusClass = ($currentHeight !== null && $currentHeight > 0) ? 'ok' : 'low';

                if ($currentHeight !== null && $currentHeight > 0) {
                    if ($currentHeight < $heightMin) {
                        $heightStatus = 'Below range';
                        $heightStatusClass = 'low';
                    } elseif ($currentHeight > $heightMax) {
                        $heightStatus = 'Above range';
                        $heightStatusClass = 'high';
                    }
                }

                $weightStatus = ($currentWeight !== null && $currentWeight > 0) ? 'On track ✓' : 'Not provided';
                $weightStatusClass = ($currentWeight !== null && $currentWeight > 0) ? 'ok' : 'low';

                if ($currentWeight !== null && $currentWeight > 0) {
                    if ($currentWeight < $weightMin) {
                        $weightStatus = 'Below range';
                        $weightStatusClass = 'low';
                    } elseif ($currentWeight > $weightMax) {
                        $weightStatus = 'Above range';
                        $weightStatusClass = 'high';
                    }
                }

                /* ============================================================
                   Target calories & Real subscription state
                   ============================================================ */
                $targetCals = isset($todayTarget) ? ($todayTarget['energy_kcal'] ?? 1700) : 1700;
                $hasUsableSubscription = (bool) ($hasUsableSubscription ?? false);
                $questionnairePending  = (bool) ($questionnairePending ?? false);
                $questionnaireUrl      = $questionnaireUrl ?? route('frontend.nutrition.questionnaire');
                $reviewPending         = (bool) ($reviewPending ?? (isset($latestPlan) && $latestPlan && $latestPlan->review_status !== 'approved'));
                $activePlanName        = $activeSubscription?->subscriptionPlan?->name ?? ucfirst((string) ($activePlanSlug ?? 'Diet'));

                /* ============================================================
                   Display labels — show unit if value exists
                   ============================================================ */
                $heightDisplay = $currentHeight ? $currentHeight . ' cm' : '—';
                $weightDisplay = $currentWeight ? $currentWeight . ' kg' : '—';

                $childName = $child->name ?? 'Your child';
            @endphp

            @if ($reviewPending)
                {{-- STATE D: Diet chart already generated and waiting for admin/nutritionist review --}}
                @if (isset($assessment) && ($currentHeight || $currentWeight))
                <div class="nf-card" style="margin-bottom: 18px;">
                    <div class="nf-card-title">{{ $childName }}'s Growth &amp; Targets</div>
                    <div class="nf-card-sub">Based on the submitted assessment ({{ $activePlanName }})</div>

                    <div class="nf-bar-card">
                        <div class="nf-bar-header">
                            <span class="nf-bar-label">Height</span>
                            <span class="nf-badge nf-badge-{{ $heightStatusClass }}">{{ $heightStatus }}</span>
                        </div>
                        <div class="nf-bar-wrap">
                            <div class="nf-bar-track">
                                <div class="nf-bar-fill" style="width: {{ $currHpct }}%;"></div>
                                <div class="nf-bar-marker" style="left: {{ $currHpct }}%;"></div>
                            </div>
                            <div class="nf-bar-labels">
                                <span>{{ $heightMin }} cm</span>
                                <span class="nf-bar-current">{{ $childName }}: {{ $heightDisplay }}</span>
                                <span>{{ $heightMax }} cm</span>
                            </div>
                        </div>
                    </div>

                    <div class="nf-bar-card" style="margin-bottom: 0;">
                        <div class="nf-bar-header">
                            <span class="nf-bar-label">Weight</span>
                            <span class="nf-badge nf-badge-{{ $weightStatusClass }}">{{ $weightStatus }}</span>
                        </div>
                        <div class="nf-bar-wrap">
                            <div class="nf-bar-track">
                                <div class="nf-bar-fill" style="width: {{ $currWpct }}%;"></div>
                                <div class="nf-bar-marker" style="left: {{ $currWpct }}%;"></div>
                            </div>
                            <div class="nf-bar-labels">
                                <span>{{ $weightMin }} kg</span>
                                <span class="nf-bar-current">{{ $childName }}: {{ $weightDisplay }}</span>
                                <span>{{ $weightMax }} kg</span>
                            </div>
                        </div>
                    </div>
                </div>
                @endif

                <div class="nf-approval-wrap">
                    <div class="nf-approval-icon" aria-hidden="true">
                        <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 22h14"/><path d="M5 2h14"/><path d="M17 22v-4.172a2 2 0 0 0-.586-1.414L12 12l-4.414 4.414A2 2 0 0 0 7 17.828V22"/><path d="M7 2v4.172a2 2 0 0 0 .586 1.414L12 12l4.414-4.414A2 2 0 0 0 17 6.172V2"/></svg>
                    </div>
                    <div class="nf-approval-title">Your diet chart is under review</div>
                    <div class="nf-approval-sub">Our nutritionist is reviewing {{ $childName }}'s personalized meal plan. As soon as it is approved by the team, your full diet chart will open right here.</div>

                    <div class="nf-approval-steps">
                        <div class="nf-astep done">
                            <div class="nf-astep-dot">✓</div>
                            <div class="nf-astep-label">Plan generated</div>
                        </div>
                        <div class="nf-astep-line"></div>
                        <div class="nf-astep active">
                            <div class="nf-astep-dot">2</div>
                            <div class="nf-astep-label">Nutritionist review</div>
                        </div>
                        <div class="nf-astep-line"></div>
                        <div class="nf-astep">
                            <div class="nf-astep-dot">3</div>
                            <div class="nf-astep-label">Chart unlocked</div>
                        </div>
                    </div>

                    <a href="{{ isset($child) && $child ? route('nutrition.child', $child->id) : route('nutrition.index') }}" class="nf-btn-primary" style="display:block; text-align:center; text-decoration:none; margin-top: 26px;">
                        Refresh Review Status
                    </a>
                </div>
            @elseif (! $hasUsableSubscription)
                {{-- STATE A: No active diet chart subscription purchased yet --}}
                <div class="nf-card" style="text-align:center;">
                    <div class="nf-approval-icon" style="margin: 0 auto 18px;" aria-hidden="true">
                        <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                    </div>
                    <div class="nf-card-title">Purchase Your Diet Plan</div>
                    <div class="nf-card-sub" style="max-width:460px; margin:8px auto 24px; line-height:1.6;">
                        You haven't purchased a personalized diet plan yet. Explore our Basic, Plus, Pro, and Premium plans to get custom daily meal charts, macro targets, and nutritionist guidance for {{ $childName }}.
                    </div>

                    <a href="{{ route('diet_chart') }}" class="nf-btn-primary" style="display:inline-flex; justify-content:center; align-items:center; text-decoration:none; max-width:340px;">
                        View All Diet Chart Plans →
                    </a>
                </div>
            @elseif ($questionnairePending)
                {{-- STATE B: Subscription purchased, questionnaire still needs to be completed --}}
                @if (isset($assessment) && ($currentHeight || $currentWeight))
                <div class="nf-card" style="margin-bottom: 18px;">
                    <div class="nf-card-title">{{ $childName }}'s Current Measurements</div>
                    <div class="nf-card-sub">Saved from previous profile ({{ $heightDisplay }} · {{ $weightDisplay }})</div>
                </div>
                @endif

                <div class="nf-card" style="text-align:center;">
                    <div class="nf-approval-icon" style="margin: 0 auto 18px;" aria-hidden="true">
                        <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                    </div>
                    <div class="nf-card-title">Complete Your Health Questionnaire</div>
                    <div class="nf-card-sub" style="max-width:480px; margin:8px auto 24px; line-height:1.6;">
                        Your <strong>{{ $activePlanName }}</strong> plan is active! Please fill out {{ $childName }}'s health, food preference, and height/weight details so we can prepare the personalized diet chart.
                    </div>

                    <a href="{{ $questionnaireUrl }}" class="nf-btn-primary" style="display:inline-flex; justify-content:center; align-items:center; text-decoration:none; max-width:360px;">
                        Fill Questionnaire &amp; Generate Chart →
                    </a>
                </div>
            @else
                {{-- STATE C: Paid + Questionnaire completed, no chart generated yet --}}
                <div class="nf-card">
                    <div class="nf-card-title">Here's what {{ $childName }} needs — and where they are</div>
                    <div class="nf-card-sub">Worked out from current measurements ({{ $activePlanName }})</div>

                    <div class="nf-section-title">Healthy targets for their age</div>

                    <!-- HEIGHT -->
                    <div class="nf-bar-card">
                        <div class="nf-bar-header">
                            <span class="nf-bar-label">
                                <span class="nf-bar-icon" aria-hidden="true">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M21.3 15.3a2.4 2.4 0 0 1 0 3.4l-2.6 2.6a2.4 2.4 0 0 1-3.4 0L2.7 8.7a2.41 2.41 0 0 1 0-3.4l2.6-2.6a2.41 2.41 0 0 1 3.4 0Z"/><path d="m14.5 12.5 2-2"/><path d="m11.5 9.5 2-2"/><path d="m8.5 6.5 2-2"/><path d="m17.5 15.5 2-2"/></svg>
                                </span>
                                Height
                            </span>
                            <span class="nf-badge nf-badge-{{ $heightStatusClass }}">{{ $heightStatus }}</span>
                        </div>
                        <div class="nf-bar-wrap">
                            <div class="nf-bar-track">
                                <div class="nf-bar-fill" style="width: {{ $currHpct }}%;"></div>
                                <div class="nf-bar-marker" style="left: {{ $currHpct }}%;"></div>
                            </div>
                            <div class="nf-bar-labels">
                                <span>{{ $heightMin }} cm</span>
                                <span class="nf-bar-current">{{ $childName }}: {{ $heightDisplay }}</span>
                                <span>{{ $heightMax }} cm</span>
                            </div>
                        </div>
                    </div>

                    <!-- WEIGHT -->
                    <div class="nf-bar-card">
                        <div class="nf-bar-header">
                            <span class="nf-bar-label">
                                <span class="nf-bar-icon nf-bar-icon--weight" aria-hidden="true">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M16 16c0 1.1-.9 2-2 2h-4a2 2 0 0 1-2-2"/><path d="m12 3 8 4-8 4-8-4 8-4Z"/><path d="M4 7v5c0 4 3.6 7 8 7s8-3 8-7V7"/></svg>
                                </span>
                                Weight
                            </span>
                            <span class="nf-badge nf-badge-{{ $weightStatusClass }}">{{ $weightStatus }}</span>
                        </div>
                        <div class="nf-bar-wrap">
                            <div class="nf-bar-track">
                                <div class="nf-bar-fill" style="width: {{ $currWpct }}%;"></div>
                                <div class="nf-bar-marker" style="left: {{ $currWpct }}%;"></div>
                            </div>
                            <div class="nf-bar-labels">
                                <span>{{ $weightMin }} kg</span>
                                <span class="nf-bar-current">{{ $childName }}: {{ $weightDisplay }}</span>
                                <span>{{ $weightMax }} kg</span>
                            </div>
                        </div>
                    </div>

                    <button id="btn-generate-plan" type="button" class="nf-btn-primary">Generate a diet chart</button>
                    <p id="generatePlanError" style="display:none; margin-top:12px; color:#b91c1c; font-weight:700; font-size:0.86rem; text-align:center;"></p>
                </div>
            @endif
        </div>

        <!-- STEP 2: LOADING SCREEN -->
        <div id="flow-step-2" class="flow-step">
            <div class="nf-loader-screen">
                <div class="nf-spinner"></div>
                <div class="nf-loader-title">Building {{ $childName }}'s<br>meal plan...</div>
                <div class="nf-check-list">
                    <div class="nf-check-item" id="load-step-1">
                        <div class="nf-check-icon">✓</div>
                        <div>Matching meals to their age</div>
                    </div>
                    <div class="nf-check-item" id="load-step-2">
                        <div class="nf-check-icon">✓</div>
                        <div>Applying your kitchen preferences</div>
                    </div>
                    <div class="nf-check-item" id="load-step-3">
                        <div class="nf-check-icon">✓</div>
                        <div>Removing foods they can't eat</div>
                    </div>
                    <div class="nf-check-item" id="load-step-4">
                        <div class="nf-check-icon">✓</div>
                        <div>Balancing {{ number_format($targetCals) }} kcal per day</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- STEP 3: WAITING FOR APPROVAL -->
        <div id="flow-step-3" class="flow-step">
            <div class="nf-approval-wrap">
                <div class="nf-approval-icon" aria-hidden="true">
                    <svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 22h14"/><path d="M5 2h14"/><path d="M17 22v-4.172a2 2 0 0 0-.586-1.414L12 12l-4.414 4.414A2 2 0 0 0 7 17.828V22"/><path d="M7 2v4.172a2 2 0 0 0 .586 1.414L12 12l4.414-4.414A2 2 0 0 0 17 6.172V2"/></svg>
                </div>
                <div class="nf-approval-title">Your diet chart is under review</div>
                <div class="nf-approval-sub">Our nutritionist is personalising {{ $childName }}'s meal plan. You'll see the full chart right here once it's approved.</div>

                <div class="nf-approval-steps">
                    <div class="nf-astep done">
                        <div class="nf-astep-dot">✓</div>
                        <div class="nf-astep-label">Plan generated</div>
                    </div>
                    <div class="nf-astep-line"></div>
                    <div class="nf-astep active">
                        <div class="nf-astep-dot">2</div>
                        <div class="nf-astep-label">Nutritionist review</div>
                    </div>
                    <div class="nf-astep-line"></div>
                    <div class="nf-astep">
                        <div class="nf-astep-dot">3</div>
                        <div class="nf-astep-label">Chart unlocked</div>
                    </div>
                </div>

                <a href="{{ route('nutrition.index') }}" class="nf-btn-primary" style="display:block; text-align:center; text-decoration:none; margin-top: 26px;">
                    Refresh Review Status
                </a>
            </div>
        </div>

    </div>
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const btn = document.getElementById('btn-generate-plan');
        const s1 = document.getElementById('flow-step-1');
        const s2 = document.getElementById('flow-step-2');
        const s3 = document.getElementById('flow-step-3');
        const errEl = document.getElementById('generatePlanError');

        if (btn) {
            btn.addEventListener('click', function () {
                btn.disabled = true;
                if (errEl) errEl.style.display = 'none';
                s1.classList.remove('active');
                s2.classList.add('active');
                window.scrollTo(0, 0);

                setTimeout(() => document.getElementById('load-step-1').classList.add('active'), 400);
                setTimeout(() => document.getElementById('load-step-2').classList.add('active'), 1000);
                setTimeout(() => document.getElementById('load-step-3').classList.add('active'), 1600);
                setTimeout(() => document.getElementById('load-step-4').classList.add('active'), 2200);

                fetch(@json(route('nutrition.generate')), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': @json(csrf_token()),
                    },
                    body: JSON.stringify({
                        child_id: @json($child->id ?? null),
                    }),
                })
                .then(async (res) => {
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok || !data.success) {
                        if (data.redirect) {
                            window.location.href = data.redirect;
                            return;
                        }
                        throw new Error(data.message || 'Unable to generate diet chart.');
                    }

                    setTimeout(() => {
                        if (data.approved) {
                            window.location.reload();
                            return;
                        }
                        s2.classList.remove('active');
                        s3.classList.add('active');
                        window.scrollTo(0, 0);
                    }, 1800);
                })
                .catch((err) => {
                    s2.classList.remove('active');
                    s1.classList.add('active');
                    btn.disabled = false;
                    if (errEl) {
                        errEl.textContent = err.message || 'Unable to generate diet chart.';
                        errEl.style.display = 'block';
                    }
                });
            });
        }
    });
</script>
@endpush
@endsection