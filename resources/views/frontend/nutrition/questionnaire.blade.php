@extends('layouts.main')
@section('title', 'NutriBuddy — Personalize Your Plan')

@section('content')
<link rel="stylesheet" href="{{ asset('css/questionnaire.css') }}?v={{ filemtime(public_path('css/questionnaire.css')) }}">

<style>
    /* ============================================================
       Height & Weight — Apply button FIXED
       ============================================================ */

    .qz-h-block {
        display: flex;
        flex-direction: column;
        gap: 10px;
        margin-bottom: 0;
    }

    .qz-h-helper {
        font-size: .82rem;
        color: #8c82a3;
        font-weight: 500;
        margin-top: 2px;
        line-height: 1.4;
    }

    .qz-h-row {
        display: flex;
        gap: 10px;
        width: 100%;
        align-items: stretch;
    }

    .qz-h-field {
        display: block;
        width: 100%;
        padding: 14px 44px 14px 18px;
        font-size: .95rem;
        font-weight: 600;
        color: #1e293b;
        background-color: #fff;
        border: 1.5px solid #e6e1f0;
        border-radius: 14px;
        cursor: pointer;
        font-family: inherit;
        outline: none;
        transition: border-color .2s, box-shadow .2s;
        appearance: none;
        -webkit-appearance: none;
        box-sizing: border-box;
        line-height: 1.5;
        min-height: 54px;
    }
    .qz-h-field.qz-h-select {
        flex: 1 1 auto;
        min-width: 0;
        background-image: url("data:image/svg+xml;charset=utf-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%237c3aed' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 18px center;
    }
    .qz-h-field:hover { border-color: #c9bce8; }
    .qz-h-field:focus {
        border-color: #845ec2;
        box-shadow: 0 0 0 4px rgba(132, 94, 194, .12);
    }

    .qz-h-unit-select {
        flex: 0 0 115px;
        padding: 14px 36px 14px 16px;
        font-size: .85rem;
        font-weight: 700;
        color: #7c3aed;
        background-color: #faf8ff;
        border: 1.5px solid #e6e1f0;
        border-radius: 14px;
        cursor: pointer;
        font-family: inherit;
        outline: none;
        appearance: none;
        -webkit-appearance: none;
        background-image: url("data:image/svg+xml;charset=utf-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='11' height='11' viewBox='0 0 24 24' fill='none' stroke='%237c3aed' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 14px center;
        transition: border-color .2s, box-shadow .2s, background-color .15s;
        box-sizing: border-box;
        min-height: 54px;
    }
    .qz-h-unit-select:hover {
        background-color: #f3ebff;
        border-color: #c9bce8;
    }
    .qz-h-unit-select:focus {
        border-color: #845ec2;
        box-shadow: 0 0 0 4px rgba(132, 94, 194, .12);
    }

    /* Custom row */
    .qz-h-custom-row {
        display: none;
        gap: 10px;
        width: 100%;
        align-items: flex-end;
    }
    .qz-h-custom-row.show { display: flex; }

    .qz-h-custom-single {
        flex: 1 1 auto;
        min-width: 0;
        padding: 14px 18px;
        font-size: .95rem;
        font-weight: 600;
        color: #1e293b;
        background-color: #fff;
        border: 1.5px solid #e6e1f0;
        border-radius: 14px;
        font-family: inherit;
        outline: none;
        transition: border-color .2s, box-shadow .2s;
        box-sizing: border-box;
        min-height: 54px;
    }
    .qz-h-custom-single:focus {
        border-color: #845ec2;
        box-shadow: 0 0 0 4px rgba(132, 94, 194, .12);
    }
    .qz-h-custom-single::placeholder { color: #b8b1c7; font-weight: 500; }

    .qz-h-ftin-wrap {
        flex: 1 1 auto;
        display: flex;
        gap: 10px;
        min-width: 0;
    }

    /* Column: label above input — NO overlap */
    .qz-h-sub {
        flex: 1 1 0;
        min-width: 0;
        display: flex;
        flex-direction: column;
        gap: 5px;
    }
    .qz-h-sub-label {
        font-size: .68rem;
        font-weight: 700;
        color: #94a3b8;
        text-transform: uppercase;
        letter-spacing: .5px;
        padding-left: 4px;
        line-height: 1;
    }
    .qz-h-sub-input {
        width: 100%;
        padding: 14px 16px;
        font-size: .95rem;
        font-weight: 600;
        color: #1e293b;
        background-color: #fff;
        border: 1.5px solid #e6e1f0;
        border-radius: 14px;
        font-family: inherit;
        outline: none;
        transition: border-color .2s, box-shadow .2s;
        box-sizing: border-box;
        min-height: 54px;
        text-align: center;
    }
    .qz-h-sub-input:focus {
        border-color: #845ec2;
        box-shadow: 0 0 0 4px rgba(132, 94, 194, .12);
    }
    .qz-h-sub-input::placeholder { color: #b8b1c7; font-weight: 500; }

    /* Native arrows */
    .qz-h-custom-single::-webkit-outer-spin-button,
    .qz-h-custom-single::-webkit-inner-spin-button,
    .qz-h-sub-input::-webkit-outer-spin-button,
    .qz-h-sub-input::-webkit-inner-spin-button {
        opacity: .55;
        height: 30px;
        cursor: pointer;
    }
    .qz-h-custom-single:hover::-webkit-outer-spin-button,
    .qz-h-custom-single:hover::-webkit-inner-spin-button,
    .qz-h-sub-input:hover::-webkit-outer-spin-button,
    .qz-h-sub-input:hover::-webkit-inner-spin-button {
        opacity: 1;
    }

    .qz-h-custom-apply {
        flex: 0 0 auto;
        padding: 0 22px;
        border: none;
        border-radius: 14px;
        background: linear-gradient(135deg, #845ec2 0%, #d65db1 100%);
        color: #fff;
        font-size: .85rem;
        font-weight: 700;
        font-family: inherit;
        cursor: pointer;
        box-shadow: 0 4px 14px rgba(132, 94, 194, .28);
        transition: transform .15s, box-shadow .15s;
        white-space: nowrap;
        min-height: 54px;
        align-self: flex-end;
    }
    .qz-h-custom-apply:hover {
        transform: translateY(-1px);
        box-shadow: 0 8px 20px rgba(132, 94, 194, .35);
    }

    /* Applied state */
    .qz-h-custom-apply.applied {
        background: linear-gradient(135deg, #22c55e 0%, #16a34a 100%);
        box-shadow: 0 4px 14px rgba(34, 197, 94, .30);
    }

    /* Warning */
    .qz-h-warn {
        display: none;
        align-items: flex-start;
        gap: 8px;
        font-size: .78rem;
        font-weight: 600;
        color: #b45309;
        background: #fef3c7;
        border-radius: 12px;
        padding: 11px 16px;
        line-height: 1.45;
        width: 100%;
        box-sizing: border-box;
    }
    .qz-h-warn.show { display: flex; }
    .qz-h-warn::before {
        content: '⚠';
        font-size: .95rem;
        line-height: 1.3;
        flex-shrink: 0;
    }

    /* Success state */
    .qz-h-warn.success {
        color: #166534;
        background: #dcfce7;
    }
    .qz-h-warn.success::before { content: '✓'; }

    /* Weight */
    .qz-w-wrap {
        display: flex;
        align-items: stretch;
        width: 100%;
        border: 1.5px solid #e6e1f0;
        border-radius: 14px;
        background: #fff;
        overflow: hidden;
        transition: border-color .2s, box-shadow .2s;
        box-sizing: border-box;
        min-height: 54px;
    }
    .qz-w-wrap:focus-within {
        border-color: #845ec2;
        box-shadow: 0 0 0 4px rgba(132, 94, 194, .12);
    }
    .qz-w-input {
        flex: 1 1 auto;
        min-width: 0;
        border: none;
        outline: none;
        background: transparent;
        padding: 14px 18px;
        font-size: .95rem;
        font-weight: 600;
        color: #1e293b;
        font-family: inherit;
        box-sizing: border-box;
        line-height: 1.5;
    }
    .qz-w-input::placeholder { color: #b8b1c7; font-weight: 500; }
    .qz-w-input::-webkit-outer-spin-button,
    .qz-w-input::-webkit-inner-spin-button {
        opacity: .55;
        height: 30px;
        cursor: pointer;
    }
    .qz-w-input:hover::-webkit-outer-spin-button,
    .qz-w-input:hover::-webkit-inner-spin-button {
        opacity: 1;
    }
    .qz-w-suffix {
        flex: 0 0 auto;
        display: flex;
        align-items: center;
        padding: 0 20px;
        font-size: .85rem;
        font-weight: 700;
        color: #a094b8;
        background: #faf8ff;
        border-left: 1.5px solid #f0ecf9;
        letter-spacing: .3px;
        user-select: none;
        pointer-events: none;
    }

    .qz-opt-tag {
        display: inline-block;
        font-size: .68rem;
        font-weight: 700;
        color: #94a3b8;
        background: #f1f5f9;
        padding: 3px 10px;
        border-radius: 999px;
        letter-spacing: .4px;
        text-transform: uppercase;
        line-height: 1.2;
        vertical-align: middle;
        margin-left: 4px;
    }

    .qz-question-block .qz-field-label {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 6px;
        margin-bottom: 0;
        line-height: 1.35;
        font-size: .98rem;
        color: #1a0535;
    }

    .qz-q-head-text .qz-sub-heading {
        margin: 0;
        font-size: .98rem;
        color: #1a0535;
        line-height: 1.35;
    }

    .qz-q-body .qz-worry-sub {
        margin-top: 0;
    }

    .qz-q-body .qz-diag-followup .qz-field-label {
        margin-bottom: 10px;
        font-size: .88rem;
    }

    @media (max-width: 560px) {
        .qz-h-unit-select {
            flex: 0 0 95px;
            padding: 14px 30px 14px 12px;
            font-size: .8rem;
        }
        .qz-h-custom-apply {
            padding: 0 16px;
            font-size: .78rem;
        }
        .qz-h-ftin-wrap { gap: 8px; }
    }

    /* ── Q31 file upload ──────────────────────────────────────────────────── */
    .qz-file-wrap {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .qz-file-label {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 14px 18px;
        border: 2px dashed #c9bce8;
        border-radius: 14px;
        background: #faf8ff;
        cursor: pointer;
        transition: border-color .2s, background .2s;
        font-size: .9rem;
        color: #7c3aed;
        font-weight: 600;
        font-family: inherit;
    }
    .qz-file-label:hover { border-color: #845ec2; background: #f3ebff; }
    .qz-file-input { display: none; }
    .qz-file-hint { font-size: .82rem; color: #94a3b8; font-weight: 500; }
    .qz-file-chosen {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px 14px;
        background: #dcfce7;
        border-radius: 10px;
        font-size: .88rem;
        color: #166534;
        font-weight: 600;
    }
    .qz-file-name { flex: 1 1 auto; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .qz-file-remove {
        flex: 0 0 auto;
        border: none;
        background: none;
        color: #dc2626;
        font-size: 1rem;
        cursor: pointer;
        line-height: 1;
        padding: 0 4px;
    }
    .qz-file-error {
        font-size: .82rem;
        color: #dc2626;
        font-weight: 600;
        min-height: 1.2em;
    }

    /* ── Q12 Diagnosed condition conditional selector ───────────────────── */
    .qz-diag-followup {
        display: none;
        flex-direction: column;
        gap: 12px;
        margin-top: 12px;
        padding: 14px 16px;
        border: 1.5px solid #e6e1f0;
        border-radius: 14px;
        background: #faf8ff;
    }
    .qz-diag-followup.show { display: flex; }
    .qz-diag-controls {
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        align-items: center;
    }
    .qz-diag-select {
        flex: 1 1 220px;
        min-width: 180px;
        padding: 11px 38px 11px 14px;
        font-size: .92rem;
        font-weight: 600;
        color: #1e293b;
        background-color: #fff;
        border: 1.5px solid #e6e1f0;
        border-radius: 12px;
        cursor: pointer;
        font-family: inherit;
        outline: none;
        appearance: none;
        -webkit-appearance: none;
        background-image: url("data:image/svg+xml;charset=utf-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='12' viewBox='0 0 24 24' fill='none' stroke='%237c3aed' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 14px center;
    }
    .qz-diag-select:focus {
        border-color: #845ec2;
        box-shadow: 0 0 0 4px rgba(132, 94, 194, .12);
    }
    .qz-diag-freq-wrap {
        display: none;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .qz-diag-freq-wrap.show { display: inline-flex; }
    .qz-diag-freq-btn {
        border: 2px solid #e8e0f5;
        border-radius: 999px;
        padding: 8px 18px;
        font-family: 'Nunito', sans-serif;
        font-weight: 700;
        font-size: .82rem;
        color: #5c5075;
        background: #fff;
        cursor: pointer;
        transition: all .18s ease;
    }
    .qz-diag-freq-btn:hover {
        border-color: #c9b3f0;
        background: #f8f4ff;
    }
    .qz-diag-freq-btn.selected {
        background: linear-gradient(135deg, #9363e7, #c45ba0);
        border-color: transparent;
        color: #fff;
        box-shadow: 0 3px 12px rgba(147, 99, 231, .3);
    }
    .qz-diag-tags {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
    }
    .qz-diag-tag {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 6px 12px;
        border-radius: 999px;
        background: #ede9fe;
        color: #4c1d95;
        font-size: .82rem;
        font-weight: 700;
    }
    .qz-diag-tag-remove {
        border: none;
        background: transparent;
        color: #6d28d9;
        font-size: .95rem;
        font-weight: 800;
        line-height: 1;
        cursor: pointer;
        padding: 0 2px;
    }

    /* ── Q37 What worries you most multi-select cards ────────────────────── */
    .qz-worry-sub {
        font-size: .84rem;
        color: #64748b;
        margin: 4px 0 12px;
    }
    .qz-worry-list {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .qz-worry-card {
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 13px 16px;
        border: 1.5px solid #e6e1f0;
        border-radius: 14px;
        background: #fff;
        cursor: pointer;
        user-select: none;
        transition: border-color .18s, background .18s, box-shadow .18s;
    }
    .qz-worry-card:hover {
        border-color: #c9b3f0;
        background: #faf8ff;
    }
    .qz-worry-card.selected {
        border-color: #845ec2;
        background: #f5eeff;
        box-shadow: 0 3px 12px rgba(132, 94, 194, .12);
    }
    .qz-worry-icon {
        flex: 0 0 auto;
        font-size: 1.45rem;
        line-height: 1;
    }
    .qz-worry-title {
        font-weight: 700;
        font-size: .92rem;
        color: #1e293b;
        line-height: 1.3;
    }
    .qz-worry-desc {
        font-size: .8rem;
        color: #64748b;
        margin-top: 2px;
        line-height: 1.35;
    }
</style>

<div class="qz-wrap">

    <div class="qz-hero">
        <div class="qz-hero-badge">{{ $plan->name }} Plan</div>
        <h1>Build a <span>personalized</span> diet chart</h1>
        <p>Answer a few questions about your child and get a nutrition plan shaped around their age, goals, and daily routine.</p>
        <div class="qz-mini-stats">
            <div class="qz-mini-stat"><strong>{{ count($questions) }}</strong><span>guided steps</span></div>
            <div class="qz-mini-stat"><strong>2</strong><span>free preview days</span></div>
            <div class="qz-mini-stat"><strong>7</strong><span>day full plan</span></div>
        </div>
    </div>

    <div class="qz-shell">

        <aside class="qz-side-panel">
            <h3>What you get</h3>
            <p>Designed for busy parents, with clean steps and output that is easy to follow at home.</p>
            <div>
                <div class="qz-check-item"><span class="qz-tick">✓</span><span>Meal ideas based on diet preference and goals</span></div>
                <div class="qz-check-item"><span class="qz-tick">✓</span><span>Daily nutrition targets for calories, protein and micronutrients</span></div>
                <div class="qz-check-item"><span class="qz-tick">✓</span><span>Parent tips and a matching NutriBuddy product suggestion</span></div>
            </div>
            <div class="qz-side-note">Tip: add height and weight if you know them. The plan still works without them, but the summary becomes more accurate.</div>
        </aside>

        <div class="qz-main">

            <div class="qz-stepper" role="tablist" aria-label="Questionnaire sections">
                @php $stepCount = count($questions); $si = 1; @endphp
                @foreach($questions as $sectionName => $sectionQuestions)
                    <button type="button"
                            class="qz-sp-step {{ $si === 1 ? 'active' : '' }}"
                            id="qzSp{{ $si }}"
                            data-step="{{ $si }}"
                            onclick="qzGoToStep({{ $si }})"
                            aria-label="Step {{ $si }}: {{ $sectionName }}"
                            @if($si === 1) aria-current="step" @endif>
                        <span class="qz-sp-ball">{{ $si }}</span>
                        <span class="qz-sp-label">{{ Str::words($sectionName, 2, '') }}</span>
                    </button>
                    @if($si < $stepCount)
                        <div class="qz-sp-line"><div class="qz-sp-line-fill" id="qzLine{{ $si }}"></div></div>
                    @endif
                    @php $si++; @endphp
                @endforeach
            </div>

            <form id="questionnaireForm" enctype="multipart/form-data" style="display:none;">
                @csrf
                <input type="hidden" name="plan_slug" value="{{ $plan->slug }}">
                <input type="hidden" name="cycle" value="{{ $cycle }}">
                @if($child)<input type="hidden" name="child_id" value="{{ $child->id }}">@endif
            </form>

            @php
                $step = 1;
                $stepEmojis = ['👶','🎯','🥗','💡','📊','🌟','🧩','📋'];
                $ageEmojis  = ['🧒','🧑','🧑‍🎓','🌟','🌟'];
                $genderEmojis = ['👦','👧','🧒'];
                $qzIconSvg = static function ($question): string {
                    $qText = strtolower((string) ($question->question ?? ''));
                    $order = (int) ($question->sort_order ?? 0);
                    $wrap = static fn (string $inner): string => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' . $inner . '</svg>';

                    return match (true) {
                        str_contains($qText, 'name') => $wrap('<circle cx="12" cy="8" r="4"/><path d="M5 20a7 7 0 0 1 14 0"/>'),
                        str_contains($qText, 'age') || str_contains($qText, 'birth') => $wrap('<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>'),
                        str_contains($qText, 'gender') || str_contains($qText, 'sex') => $wrap('<circle cx="9" cy="7" r="3.5"/><path d="M2 20a7 7 0 0 1 14 0"/><circle cx="17.5" cy="8.5" r="2.5"/><path d="M18 14a4.5 4.5 0 0 1 4 4.5V20"/>'),
                        str_contains($qText, 'weight') => $wrap('<rect x="3" y="4" width="18" height="16" rx="3"/><path d="M8 10a4 4 0 0 1 8 0"/><path d="M12 10l2-2"/>'),
                        str_contains($qText, 'height') => $wrap('<path d="M8 3v18M8 6h4M8 10h3M8 14h4M8 18h3M16 4l-2 2M16 4l2 2M16 4v16M16 20l-2-2M16 20l2-2"/>'),
                        str_contains($qText, 'diet type') => $wrap('<path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/>'),
                        str_contains($qText, 'allerg') || str_contains($qText, 'intoleran') => $wrap('<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="M12 8v4M12 16h.01"/>'),
                        str_contains($qText, 'region') || str_contains($qText, 'cuisine') => $wrap('<circle cx="12" cy="10" r="3"/><path d="M12 2a8 8 0 0 0-8 8c0 5.25 8 12 8 12s8-6.75 8-12a8 8 0 0 0-8-8Z"/>'),
                        str_contains($qText, 'meal pattern') => $wrap('<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>'),
                        str_contains($qText, 'milk') || str_contains($qText, 'dairy') => $wrap('<path d="M7 3h10l-1.5 17a2 2 0 0 1-2 1.8h-3a2 2 0 0 1-2-1.8L7 3Z"/><path d="M7.5 9h9"/>'),
                        str_contains($qText, 'oil') || str_contains($qText, 'water') => $wrap('<path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/>'),
                        str_contains($qText, 'diagnosed') || str_contains($qText, 'medicine') || $order === 12 => $wrap('<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/><path d="M12 7v6M9 10h6"/>'),
                        str_contains($qText, 'activity') => $wrap('<circle cx="13" cy="4.5" r="2"/><path d="M7 17l3-4 2 2 4-4"/><path d="M10 13l-2-4 5-1 3 3"/><path d="M14 15l1 5"/>'),
                        str_contains($qText, 'screen') => $wrap('<rect x="2" y="3" width="20" height="14" rx="2"/><path d="M8 21h8M12 17v4"/>'),
                        str_contains($qText, 'sleep') => $wrap('<path d="M2 17v-5a2 2 0 0 1 2-2h14a4 4 0 0 1 4 4v3"/><path d="M2 17h20M6 10V7M13 6h4l-4 4h4"/>'),
                        str_contains($qText, 'appetite') => $wrap('<path d="M4 3v7a2 2 0 0 0 2 2h0a2 2 0 0 0 2-2V3M6 3v18M16 3c-1.5 0-2.5 1.8-2.5 4s1 4 2.5 4v10"/>'),
                        str_contains($qText, 'favourite') || str_contains($qText, 'must-have') || $order === 17 => $wrap('<path d="M19 14c1.49-1.46 3-3.21 3-5.5A5.5 5.5 0 0 0 16.5 3c-1.76 0-3 .5-4.5 2-1.5-1.5-2.74-2-4.5-2A5.5 5.5 0 0 0 2 8.5c0 2.3 1.5 4.05 3 5.5l7 7Z"/>'),
                        str_contains($qText, 'disliked') || str_contains($qText, 'refused') || $order === 18 => $wrap('<circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/>'),
                        str_contains($qText, 'eating out') || str_contains($qText, 'tiffin') => $wrap('<path d="M6 7h12l1 13H5L6 7Z"/><path d="M9 7V5a3 3 0 0 1 6 0v2"/>'),
                        str_contains($qText, 'goal') || $order === 22 => $wrap('<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.5"/>'),
                        str_contains($qText, 'growth trend') => $wrap('<path d="M3 17l6-6 4 4 8-8"/><path d="M17 7h4v4"/>'),
                        str_contains($qText, 'bowel') || str_contains($qText, 'snapshot') => $wrap('<path d="M3 12h4l3-7 4 14 3-7h4"/>'),
                        str_contains($qText, 'falls ill') => $wrap('<path d="M14 14.76V3.5a2.5 2.5 0 0 0-5 0v11.26a4.5 4.5 0 1 0 5 0Z"/>'),
                        str_contains($qText, 'visible signs') || $order === 26 => $wrap('<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>'),
                        str_contains($qText, 'sunlight') || str_contains($qText, 'outdoor') => $wrap('<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>'),
                        str_contains($qText, 'deworm') => $wrap('<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"/><path d="M9 12l2 2 4-4"/>'),
                        str_contains($qText, 'supplement') || $order === 29 => $wrap('<path d="M10.5 20.5 19 12a4.95 4.95 0 1 0-7-7l-8.5 8.5a4.95 4.95 0 1 0 7 7Z"/><path d="M8.5 8.5l7 7"/>'),
                        str_contains($qText, 'blood report') => $wrap('<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8M8 17h6"/>'),
                        str_contains($qText, 'periods') || str_contains($qText, 'puberty') || str_contains($qText, 'spurt') || $order === 32 => $wrap('<path d="M12 3l1.8 4.2L18 9l-4.2 1.8L12 15l-1.8-4.2L6 9l4.2-1.8L12 3Z"/><path d="M19 15l.9 2.1L22 18l-2.1.9L19 21l-.9-2.1L16 18l2.1-.9L19 15Z"/>'),
                        str_contains($qText, 'family') => $wrap('<circle cx="9" cy="7" r="3"/><path d="M3 20a6 6 0 0 1 12 0"/><circle cx="17" cy="9" r="2.5"/><path d="M16 20h6a4.5 4.5 0 0 0-4.5-4.5"/>'),
                        str_contains($qText, 'budget') => $wrap('<rect x="2" y="5" width="20" height="14" rx="2"/><path d="M16 12h2M2 9h20"/>'),
                        str_contains($qText, 'worr') || $order === 37 => $wrap('<circle cx="12" cy="12" r="9"/><path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3M12 17h.01"/>'),
                        default => $wrap('<circle cx="12" cy="12" r="9"/><path d="M12 8v4M12 16h.01"/>'),
                    };
                };
            @endphp

            @foreach($questions as $sectionName => $sectionQuestions)
            <div class="qz-step-panel {{ $step === 1 ? 'active' : '' }}" id="qzPanel{{ $step }}">

                <div class="qz-step-head">
                    <span class="qz-step-emoji">{{ $stepEmojis[($step-1) % count($stepEmojis)] }}</span>
                    <div class="qz-section-badge">Section {{ $step }} of {{ $stepCount }}</div>
                    <h3>{{ $sectionName }}</h3>
                    <p>Please fill in the details below to personalize your child's plan.</p>
                </div>

                @foreach($sectionQuestions as $q)
                @php
                    $ql = strtolower($q->question);
                    $isHeight    = str_contains($ql, 'height');
                    $isWeight    = str_contains($ql, 'weight');
                    $isName      = str_contains($ql, 'name');
                    $isAgeQ      = preg_match('/\bage\b/i', $ql) === 1 && $q->answer_type === 'Choice';
                    $isGenderQ   = str_contains($ql, 'gender') || str_contains($ql, 'sex');
                    $isMulti     = $q->answer_type === 'Multi'
                        || (str_contains($ql, 'region') && str_contains($ql, 'cuisine'))
                        || $q->sort_order === 22
                        || str_contains($ql, 'main goal');
                    // Q12: diagnosed condition or medicine Yes/No -> text input
                    $isDiagnosedConditionQ = ($q->sort_order === 12)
                        || str_contains($ql, 'diagnosed condition');
                    // Q19: food-frequency snapshot dropdown + Rarely/Daily
                    $isFoodFreqQ = ($q->sort_order === 19)
                        || str_contains($ql, 'food-frequency');
                    // Q32: periods question — hidden until gender is known, default hidden
                    $isPeriodsQ  = $q->sort_order === 32
                        || str_contains($ql, 'periods started');
                    // Q31: blood report — file upload
                    $isFileQ     = $q->answer_type === 'File'
                        || (str_contains($ql, 'blood report') && str_contains($ql, 'latest'));
                    // Q26: visible signs — exclusive "none" options
                    $isVisibleSignsQ = $q->sort_order === 26
                        || str_contains($ql, 'visible signs');
                    // Q37: worries card multi-select
                    $isWorryQ = ($q->sort_order === 37)
                        || str_contains($ql, 'biggest worry')
                        || str_contains($ql, 'worries you most');
                    // Q17/Q18: favourite & disliked foods multi-select + Other + exclusive last option
                    $isFavouriteFoodsQ = ($q->sort_order === 17)
                        || str_contains($ql, 'favourite')
                        || str_contains($ql, 'must-have');
                    $isDislikedFoodsQ = ($q->sort_order === 18)
                        || str_contains($ql, 'disliked')
                        || str_contains($ql, 'refused foods');
                    // Q29: nutritional supplements Yes/No -> multi-select + Other + optional brand/dosage
                    $isSupplementQ = ($q->sort_order === 29)
                        || str_contains($ql, 'supplement');
                    // Q23 legacy format: "Gaining well / About the same / Lost weight • vs peers: smaller / average / larger"
                    $isGrowthFollowupQ = str_contains($ql, 'growth trend')
                        && str_contains(strtolower((string) $q->options_scale), 'vs peers:');
                @endphp

                <div class="qz-question-block{{ $isPeriodsQ ? ' qz-hidden-for-boy' : '' }}"
                     data-qid="{{ $q->id }}"
                     @if($isPeriodsQ) data-qz-periods-question style="{{ strtolower((string) ($child?->sex ?? '')) === 'girl' ? '' : 'display:none;' }}" @endif>

                    @if($isFavouriteFoodsQ || $isDislikedFoodsQ)
                        @php
                            $favExclusiveOpt = $isDislikedFoodsQ
                                ? 'No specific food dislikes'
                                : 'No specific favourite food';
                            $favOtherPlaceholder = $isDislikedFoodsQ
                                ? 'Please specify disliked foods (e.g. lauki, karela)'
                                : 'Please specify favourite foods (e.g. paneer, idli, banana)';
                            $favOptions = [
                                'Fruits',
                                'Vegetables',
                                'Milk & dairy products',
                                'Dal, pulses & sprouts',
                                'Roti, rice & cereals',
                                'Nuts & seeds',
                                'Eggs',
                                'Non-vegetarian foods',
                                'Fast food & sweets',
                                'Other (Please specify)',
                                $favExclusiveOpt,
                            ];
                        @endphp
                        <div class="qz-q-head">
                            <span class="qz-q-icon" aria-hidden="true">{!! $qzIconSvg($q) !!}</span>
                            <div class="qz-q-head-text">
                                <label class="qz-field-label">
                                    {{ $q->question }} <span style="color:#e84040">*</span>
                                    <span style="font-size:.7rem;color:#aaa;font-weight:500;margin-left:4px">(Select all that apply)</span>
                                </label>
                            </div>
                        </div>
                        <div class="qz-q-body">
                            <div class="qz-choice-row" id="favRow_{{ $q->id }}" data-qz-exclusive="{{ $favExclusiveOpt }}">
                                @foreach($favOptions as $favOpt)
                                <div class="qz-choice-chip"
                                     data-val="{{ $favOpt }}"
                                     @if($favOpt === $favExclusiveOpt) data-qz-exclusive-chip="true" @endif
                                     onclick="qzFavSelectChip(this,'{{ $q->id }}')">
                                    {{ $favOpt }}
                                </div>
                                @endforeach
                            </div>
                            <div class="qz-diag-followup" id="favOtherWrap_{{ $q->id }}">
                                <input type="text"
                                       class="qz-text-input"
                                       id="favOtherInput_{{ $q->id }}"
                                       placeholder="{{ $favOtherPlaceholder }}"
                                       oninput="qzFavSync('{{ $q->id }}')">
                            </div>
                            <input type="hidden" class="qz-form-field" data-qid="{{ $q->id }}" id="hidFav_{{ $q->id }}" data-qz-json="true" required>
                            <div class="qz-error" id="qzErr_{{ $q->id }}">&#9888;&#xFE0F; This field is required.</div>
                        </div>

                    @elseif($isSupplementQ)
                        @php
                            $supplementOptions = [
                                'Multivitamins',
                                'Vitamin D',
                                'Vitamin B12',
                                'Vitamin C',
                                'Calcium',
                                'Iron',
                                'Omega-3 / DHA',
                                'Protein powder / Health drinks',
                                'Probiotics / Prebiotics',
                                'Immunity supplements',
                                'Brain & memory supplements',
                                'Ayurvedic / Herbal supplements',
                                'Other (Please specify)',
                            ];
                        @endphp
                        <div class="qz-q-head">
                            <span class="qz-q-icon" aria-hidden="true">{!! $qzIconSvg($q) !!}</span>
                            <div class="qz-q-head-text">
                                <label class="qz-field-label">
                                    Is your child currently taking any nutritional supplements? <span style="color:#e84040">*</span>
                                </label>
                            </div>
                        </div>
                        <div class="qz-q-body">
                            <div class="qz-choice-row" id="suppYesNoRow_{{ $q->id }}">
                                <div class="qz-choice-chip"
                                     data-val="Yes"
                                     onclick="qzSuppSelectYesNo('{{ $q->id }}','Yes',this)">Yes</div>
                                <div class="qz-choice-chip"
                                     data-val="No"
                                     onclick="qzSuppSelectYesNo('{{ $q->id }}','No',this)">No</div>
                            </div>
                            <div class="qz-diag-followup" id="suppFollowup_{{ $q->id }}">
                                <label class="qz-field-label">
                                    If yes, which supplements is your child taking? <span style="color:#e84040">*</span>
                                    <span style="font-size:.7rem;color:#aaa;font-weight:500;margin-left:4px">(Select all that apply)</span>
                                </label>
                                <div class="qz-choice-row" id="suppRow_{{ $q->id }}">
                                    @foreach($supplementOptions as $suppOpt)
                                    <div class="qz-choice-chip"
                                         data-val="{{ $suppOpt }}"
                                         onclick="qzSuppToggleChip(this,'{{ $q->id }}')">
                                        {{ $suppOpt }}
                                    </div>
                                    @endforeach
                                </div>
                                <div id="suppOtherWrap_{{ $q->id }}" style="display:none;">
                                    <input type="text"
                                           class="qz-text-input"
                                           id="suppOtherInput_{{ $q->id }}"
                                           placeholder="Please specify other supplement"
                                           oninput="qzSuppSync('{{ $q->id }}')">
                                </div>
                                <div>
                                    <label class="qz-field-label" for="suppDetailsInput_{{ $q->id }}">
                                        Supplement name, brand and daily dosage
                                        <span class="qz-opt-tag">Optional</span>
                                    </label>
                                    <input type="text"
                                           class="qz-text-input"
                                           id="suppDetailsInput_{{ $q->id }}"
                                           placeholder="e.g. Zincovit syrup, 5 ml once daily"
                                           oninput="qzSuppSync('{{ $q->id }}')">
                                </div>
                            </div>
                            <input type="hidden" class="qz-form-field" data-qid="{{ $q->id }}" id="hidSupp_{{ $q->id }}" data-qz-scalar="true" required>
                            <div class="qz-error" id="qzErr_{{ $q->id }}">&#9888;&#xFE0F; This field is required.</div>
                        </div>

                    @elseif($isWorryQ)
                        @php
                            $worryOptions = [
                                ['icon' => '🤧', 'title' => 'Gets sick too often', 'desc' => 'Frequent colds, cough, fever — low immunity'],
                                ['icon' => '🧠', 'title' => 'Focus & memory issues', 'desc' => 'Difficulty concentrating, poor academics'],
                                ['icon' => '📏', 'title' => 'Height / weight concerns', 'desc' => 'Not growing as expected for age'],
                                ['icon' => '🫁', 'title' => 'Digestive issues', 'desc' => 'Constipation, bloating, irregular stomach'],
                                ['icon' => '⚡', 'title' => 'Low energy / always tired', 'desc' => 'Fatigue, lacks enthusiasm'],
                                ['icon' => '✨', 'title' => 'Skin & hair issues', 'desc' => 'Dry skin, rashes, eczema'],
                                ['icon' => '😴', 'title' => 'Sleep problems', 'desc' => 'Trouble falling or staying asleep'],
                            ];
                        @endphp
                        <div class="qz-q-head">
                            <span class="qz-q-icon" aria-hidden="true">{!! $qzIconSvg($q) !!}</span>
                            <div class="qz-q-head-text">
                                <label class="qz-field-label">
                                    What worries you most? <span style="color:#e84040">*</span>
                                </label>
                                <div class="qz-h-helper">Select all that apply</div>
                            </div>
                        </div>
                        <div class="qz-q-body">
                            <div class="qz-worry-list" id="worryList_{{ $q->id }}">
                                @foreach($worryOptions as $worry)
                                <div class="qz-worry-card"
                                     data-val="{{ $worry['title'] }}"
                                     onclick="qzSelectWorryCard(this,'worryList_{{ $q->id }}','{{ $q->id }}')">
                                    <span class="qz-worry-icon" aria-hidden="true">{{ $worry['icon'] }}</span>
                                    <div>
                                        <div class="qz-worry-title">{{ $worry['title'] }}</div>
                                        <div class="qz-worry-desc">{{ $worry['desc'] }}</div>
                                    </div>
                                </div>
                                @endforeach
                            </div>
                            <input type="hidden" class="qz-form-field" data-qid="{{ $q->id }}" id="hidWorry_{{ $q->id }}" required>
                            <div class="qz-error" id="qzErr_{{ $q->id }}">&#9888;&#xFE0F; This field is required.</div>
                        </div>

                    @elseif($isDiagnosedConditionQ)
                        <div class="qz-q-head">
                            <span class="qz-q-icon" aria-hidden="true">{!! $qzIconSvg($q) !!}</span>
                            <div class="qz-q-head-text">
                                <label class="qz-field-label">
                                    {{ $q->question }} <span style="color:#e84040">*</span>
                                </label>
                            </div>
                        </div>
                        <div class="qz-q-body">
                            <div class="qz-choice-row" id="diagYesNoRow_{{ $q->id }}">
                                <div class="qz-choice-chip"
                                     data-val="Yes"
                                     onclick="qzDiagSelectYesNo('{{ $q->id }}', 'Yes', this)">Yes</div>
                                <div class="qz-choice-chip"
                                     data-val="No"
                                     onclick="qzDiagSelectYesNo('{{ $q->id }}', 'No', this)">No</div>
                            </div>
                            <div class="qz-diag-followup" id="diagFollowup_{{ $q->id }}">
                                <label class="qz-field-label" for="diagTextInput_{{ $q->id }}">
                                    Please mention the diagnosed condition or medicine <span style="color:#e84040">*</span>
                                </label>
                                <input type="text"
                                       class="qz-text-input"
                                       id="diagTextInput_{{ $q->id }}"
                                       placeholder="e.g. Asthma, thyroid, iron syrup"
                                       oninput="qzDiagTextChanged('{{ $q->id }}')">
                            </div>
                            <input type="hidden"
                                   class="qz-form-field"
                                   data-qid="{{ $q->id }}"
                                   data-qz-scalar="true"
                                   id="hidDiag_{{ $q->id }}"
                                   required>
                            <div class="qz-error" id="qzErr_{{ $q->id }}">&#9888;&#xFE0F; This field is required.</div>
                        </div>

                    @elseif($isFoodFreqQ)
                        @php
                            $foodFreqItems = ['Fruit', 'Vegetables', 'Dal/pulses', 'Egg/Non Veg', 'Milk/curd', 'Junk/fried', 'Sugary drinks'];
                        @endphp
                        <div class="qz-q-head">
                            <span class="qz-q-icon" aria-hidden="true">{!! $qzIconSvg($q) !!}</span>
                            <div class="qz-q-head-text">
                                <label class="qz-field-label">
                                    {{ $q->question }} <span style="color:#e84040">*</span>
                                </label>
                                <div class="qz-h-helper">Select a food group, choose Rarely or Daily, and repeat as needed</div>
                            </div>
                        </div>
                        <div class="qz-q-body">
                            <div class="qz-diag-followup show" id="foodFreqWrap_{{ $q->id }}" style="margin-top:0;">
                                <div class="qz-diag-controls">
                                    <select class="qz-diag-select"
                                            id="foodFreqSelect_{{ $q->id }}"
                                            aria-label="Select food group"
                                            onchange="qzFoodFreqChanged('{{ $q->id }}', this.value)">
                                        <option value="">Select food item...</option>
                                        @foreach($foodFreqItems as $foodFreqItem)
                                            <option value="{{ $foodFreqItem }}">{{ $foodFreqItem }}</option>
                                        @endforeach
                                    </select>
                                    <div class="qz-diag-freq-wrap" id="foodFreqBtns_{{ $q->id }}">
                                        <button type="button"
                                                class="qz-diag-freq-btn"
                                                data-freq="Rarely"
                                                onclick="qzFoodFreqSelect('{{ $q->id }}', 'Rarely')">Rarely</button>
                                        <button type="button"
                                                class="qz-diag-freq-btn"
                                                data-freq="Daily"
                                                onclick="qzFoodFreqSelect('{{ $q->id }}', 'Daily')">Daily</button>
                                    </div>
                                </div>
                                <div class="qz-diag-tags" id="foodFreqTags_{{ $q->id }}"></div>
                            </div>
                            <input type="hidden"
                                   class="qz-form-field"
                                   data-qid="{{ $q->id }}"
                                   data-qz-scalar="true"
                                   id="hidFoodFreq_{{ $q->id }}"
                                   required>
                            <div class="qz-error" id="qzErr_{{ $q->id }}">&#9888;&#xFE0F; This field is required.</div>
                        </div>

                    @elseif($isPeriodsQ)
                        <div class="qz-q-head">
                            <span class="qz-q-icon" aria-hidden="true">{!! $qzIconSvg($q) !!}</span>
                            <div class="qz-q-head-text">
                                <label class="qz-field-label">
                                    {{ $q->question }} <span style="color:#e84040">*</span>
                                </label>
                            </div>
                        </div>
                        <div class="qz-q-body">
                            <div class="qz-choice-row" id="periodsRow_{{ $q->id }}">
                                <div class="qz-choice-chip"
                                     data-val="Not yet"
                                     onclick="qzPeriodsSelect('{{ $q->id }}', 'Not yet', this)">Not yet</div>
                                <div class="qz-choice-chip"
                                     data-val="Yes"
                                     onclick="qzPeriodsSelect('{{ $q->id }}', 'Yes', this)">Yes</div>
                            </div>
                            <div class="qz-diag-followup" id="periodsAgeWrap_{{ $q->id }}">
                                <label class="qz-field-label" for="periodsAgeInput_{{ $q->id }}">
                                    Age started (years) <span style="color:#e84040">*</span>
                                </label>
                                <input type="number"
                                       min="6"
                                       max="20"
                                       step="1"
                                       class="qz-text-input"
                                       id="periodsAgeInput_{{ $q->id }}"
                                       placeholder="e.g. 12"
                                       oninput="qzPeriodsAgeChanged('{{ $q->id }}')">
                            </div>
                            <input type="hidden"
                                   class="qz-form-field"
                                   data-qid="{{ $q->id }}"
                                   data-qz-scalar="true"
                                   id="hidPeriods_{{ $q->id }}"
                                   required>
                            <div class="qz-error" id="qzErr_{{ $q->id }}">&#9888;&#xFE0F; This field is required.</div>
                        </div>

                    @elseif($q->answer_type === 'Text' || $q->answer_type === 'Date' || $q->answer_type === 'Number')

                        {{-- HEIGHT --}}
                        @if($isHeight)
                            <div class="qz-h-block" id="h_block_{{ $q->id }}">
                                <div class="qz-q-head">
                                    <span class="qz-q-icon" aria-hidden="true">{!! $qzIconSvg($q) !!}</span>
                                    <div class="qz-q-head-text">
                                        <label class="qz-field-label">
                                            {{ $q->question }} <span style="color:#e84040">*</span>
                                        </label>
                                        <div class="qz-h-helper">Enter your current height</div>
                                    </div>
                                </div>

                                <div class="qz-q-body">
                                    <div class="qz-h-row">
                                        <select class="qz-h-field qz-h-select"
                                                id="h_select_{{ $q->id }}"
                                                onchange="qzHeightChanged('{{ $q->id }}', this.value)">
                                        </select>

                                        <select class="qz-h-unit-select"
                                                id="h_unit_select_{{ $q->id }}"
                                                onchange="qzSetHeightMode('{{ $q->id }}', this.value)">
                                            <option value="ft">ft / in</option>
                                            <option value="cm">cm</option>
                                        </select>
                                    </div>

                                    <div class="qz-h-custom-row" id="h_custom_row_{{ $q->id }}" style="margin-top:10px;">
                                        {{-- CM --}}
                                        <input type="number"
                                               min="30" max="250" step="1"
                                               class="qz-h-custom-single"
                                               id="h_custom_cm_{{ $q->id }}"
                                               placeholder="e.g. 173"
                                               style="display:none;">

                                        {{-- FT/IN --}}
                                        <div class="qz-h-ftin-wrap" id="h_custom_ftin_{{ $q->id }}" style="display:none;">
                                            <div class="qz-h-sub">
                                                <span class="qz-h-sub-label">Feet</span>
                                                <input type="number"
                                                       min="0" max="8" step="1"
                                                       class="qz-h-sub-input"
                                                       id="h_custom_ft_{{ $q->id }}"
                                                       placeholder="5">
                                            </div>
                                            <div class="qz-h-sub">
                                                <span class="qz-h-sub-label">Inches</span>
                                                <input type="number"
                                                       min="0" max="11" step="1"
                                                       class="qz-h-sub-input"
                                                       id="h_custom_in_{{ $q->id }}"
                                                       placeholder="7">
                                            </div>
                                        </div>

                                        <button type="button"
                                                class="qz-h-custom-apply"
                                                id="h_apply_{{ $q->id }}"
                                                onclick="qzApplyCustomHeight('{{ $q->id }}')">Apply</button>
                                    </div>

                                    <div class="qz-h-warn" id="h_warn_{{ $q->id }}"></div>

                                    {{-- required: JS step-validation checks .qz-form-field[required] before allowing
                                         Next/Submit. The value is written by qzHeightChanged (dropdown pick) or
                                         qzApplyCustomHeight (custom entry). qzSubmit also calls qzApplyCustomHeight
                                         automatically when customActive is true, so clicking Submit without Apply
                                         still captures the typed value. --}}
                                    <input type="hidden" class="qz-form-field" data-qid="{{ $q->id }}" id="h_hid_{{ $q->id }}" required>
                                    <div class="qz-error" id="qzErr_{{ $q->id }}">&#9888;&#xFE0F; This field is required.</div>
                                </div>
                            </div>

                        {{-- WEIGHT --}}
                        @elseif($isWeight)
                            <div class="qz-h-block" id="w_block_{{ $q->id }}">
                                <div class="qz-q-head">
                                    <span class="qz-q-icon" aria-hidden="true">{!! $qzIconSvg($q) !!}</span>
                                    <div class="qz-q-head-text">
                                        <label class="qz-field-label">
                                            {{ $q->question }} <span style="color:#e84040">*</span>
                                        </label>
                                        <div class="qz-h-helper">Enter weight in kilograms</div>
                                    </div>
                                </div>
                                <div class="qz-q-body">
                                    <div class="qz-w-wrap">
                                        <input type="number" step="any" min="0"
                                               class="qz-w-input qz-form-field qz-weight-input"
                                               data-qid="{{ $q->id }}"
                                               id="w_val_{{ $q->id }}"
                                               placeholder="e.g. 22"
                                               required>
                                        <span class="qz-w-suffix">kg</span>
                                    </div>
                                    <div class="qz-error" id="qzErr_{{ $q->id }}">&#9888;&#xFE0F; This field is required.</div>
                                </div>
                            </div>

                        @else
                            <div class="qz-q-head">
                                <span class="qz-q-icon" aria-hidden="true">{!! $qzIconSvg($q) !!}</span>
                                <div class="qz-q-head-text">
                                    <label class="qz-field-label">
                                        {{ $q->question }} <span style="color:#e84040">*</span>
                                    </label>
                                </div>
                            </div>
                            <div class="qz-q-body">
                                <input type="{{ $q->answer_type === 'Date' ? 'date' : 'text' }}"
                                       class="qz-text-input qz-form-field"
                                       data-qid="{{ $q->id }}"
                                       placeholder="{{ $isName ? 'e.g. Aarav Sharma' : '' }}"
                                       required>
                                <div class="qz-error" id="qzErr_{{ $q->id }}">&#9888;&#xFE0F; This field is required.</div>
                            </div>
                        @endif

                    @elseif($q->answer_type === 'Choice' || $q->answer_type === 'Multi')
                        @php
                            $opts = array_values(array_filter(array_map('trim', preg_split('/\s+\/\s+|\s*[·•]\s*/u', (string) $q->options_scale, -1, PREG_SPLIT_NO_EMPTY) ?: []), fn ($o) => $o !== ''));
                        @endphp

                        @if($isGrowthFollowupQ)
                            @php
                                [$growthMainRaw, $growthPeerRaw] = array_pad(
                                    preg_split('/\s*[·•]?\s*vs\s+peers\s*:\s*/iu', (string) $q->options_scale, 2) ?: [],
                                    2,
                                    ''
                                );
                                $growthMainOpts = array_values(array_filter(array_map('trim', preg_split('/\s+\/\s+|\s*[·•]\s*/u', (string) $growthMainRaw, -1, PREG_SPLIT_NO_EMPTY) ?: []), fn ($o) => $o !== ''));
                                $growthPeerOpts = array_values(array_filter(array_map(fn ($o) => ucfirst(strtolower(trim($o))), preg_split('/\s+\/\s+|\s*[·•]\s*/u', (string) $growthPeerRaw, -1, PREG_SPLIT_NO_EMPTY) ?: []), fn ($o) => $o !== ''));
                            @endphp
                            <div class="qz-q-head">
                                <span class="qz-q-icon" aria-hidden="true">{!! $qzIconSvg($q) !!}</span>
                                <div class="qz-q-head-text">
                                    <label class="qz-field-label">
                                        {{ $q->question }} <span style="color:#e84040">*</span>
                                    </label>
                                </div>
                            </div>
                            <div class="qz-q-body">
                                <div class="qz-choice-row" id="growthMainRow_{{ $q->id }}">
                                    @foreach($growthMainOpts as $growthOpt)
                                    <div class="qz-choice-chip"
                                         data-val="{{ $growthOpt }}"
                                         onclick="qzGrowthSelectMain('{{ $q->id }}', '{{ addslashes($growthOpt) }}', this)">
                                        {{ $growthOpt }}
                                    </div>
                                    @endforeach
                                </div>
                                <div class="qz-diag-followup" id="growthPeerWrap_{{ $q->id }}">
                                    <label class="qz-field-label">
                                        Compared to children of the same age (vs peers) <span style="color:#e84040">*</span>
                                    </label>
                                    <div class="qz-choice-row" id="growthPeerRow_{{ $q->id }}">
                                        @foreach($growthPeerOpts as $peerOpt)
                                        <div class="qz-choice-chip"
                                             data-val="{{ $peerOpt }}"
                                             onclick="qzGrowthSelectPeer('{{ $q->id }}', '{{ addslashes($peerOpt) }}', this)">
                                            {{ $peerOpt }}
                                        </div>
                                        @endforeach
                                    </div>
                                </div>
                                <input type="hidden" class="qz-form-field" data-qid="{{ $q->id }}" id="hidGrowth_{{ $q->id }}" required>
                                <div class="qz-error" id="qzErr_{{ $q->id }}">&#9888;&#xFE0F; This field is required.</div>
                            </div>

                        @elseif($isAgeQ)
                            <div class="qz-q-head">
                                <span class="qz-q-icon" aria-hidden="true">{!! $qzIconSvg($q) !!}</span>
                                <div class="qz-q-head-text">
                                    <div class="qz-sub-heading">Age Group</div>
                                </div>
                            </div>
                            <div class="qz-q-body">
                                <div class="qz-age-grid" id="ageGrid_{{ $q->id }}">
                                    @foreach($opts as $idx => $opt)
                                    <div class="qz-age-card" data-val="{{ $opt }}"
                                         onclick="qzSelectCard(this,'ageGrid_{{ $q->id }}','{{ $q->id }}',false)">
                                        <span class="qz-age-emoji">{{ $ageEmojis[$idx] ?? '🧒' }}</span>
                                        <span class="qz-age-range">{{ $opt }}</span>
                                    </div>
                                    @endforeach
                                </div>
                                <input type="hidden" class="qz-form-field" data-qid="{{ $q->id }}" id="hidAge_{{ $q->id }}" required>
                                <div class="qz-error" id="qzErr_{{ $q->id }}">&#9888;&#xFE0F; This field is required.</div>
                            </div>

                        @elseif($isGenderQ)
                            <div class="qz-q-head">
                                <span class="qz-q-icon" aria-hidden="true">{!! $qzIconSvg($q) !!}</span>
                                <div class="qz-q-head-text">
                                    <div class="qz-sub-heading">Gender <span style="color:#e84040">*</span></div>
                                </div>
                            </div>
                            <div class="qz-q-body">
                                <div class="qz-gender-row" id="genderGrid_{{ $q->id }}">
                                    @foreach($opts as $idx => $opt)
                                    <div class="qz-gender-card" data-val="{{ $opt }}"
                                         onclick="qzSelectCard(this,'genderGrid_{{ $q->id }}','{{ $q->id }}',false); qzUpdatePeriodsVisibility(this.dataset.val)">
                                        <span class="qz-gender-emoji">{{ $genderEmojis[$idx] ?? '🧒' }}</span>
                                        <div class="qz-gender-name">{{ $opt }}</div>
                                    </div>
                                    @endforeach
                                </div>
                                <input type="hidden" class="qz-form-field" data-qid="{{ $q->id }}" id="hidGender_{{ $q->id }}" required>
                                <div class="qz-error" id="qzErr_{{ $q->id }}">&#9888;&#xFE0F; This field is required.</div>
                            </div>

                        @else
                            <div class="qz-q-head">
                                <span class="qz-q-icon" aria-hidden="true">{!! $qzIconSvg($q) !!}</span>
                                <div class="qz-q-head-text">
                                    <label class="qz-field-label">
                                        {{ $q->question }} <span style="color:#e84040">*</span>
                                        @if($isMulti)<span style="font-size:.7rem;color:#aaa;font-weight:500;margin-left:4px">(Select all that apply)</span>@endif
                                    </label>
                                </div>
                            </div>
                            @php
                                $exclusiveLookup = ['none', 'none of the above', 'not sure', 'no preference'];
                                $exclusiveOpts = $isMulti
                                    ? array_values(array_filter($opts, fn ($o) => in_array(strtolower(trim((string) $o)), $exclusiveLookup, true)))
                                    : [];
                            @endphp
                            <div class="qz-q-body">
                                <div class="qz-choice-row" id="choiceRow_{{ $q->id }}"
                                    @if($exclusiveOpts) data-qz-exclusive="{{ implode('|', $exclusiveOpts) }}" @endif>
                                    @foreach($opts as $opt)
                                    <div class="qz-choice-chip"
                                         data-val="{{ $opt }}"
                                         @if(in_array($opt, $exclusiveOpts, true)) data-qz-exclusive-chip="true" @endif
                                         onclick="qzSelectChip(this,'choiceRow_{{ $q->id }}','{{ $q->id }}',{{ $isMulti ? 'true' : 'false' }})">
                                        {{ $q->question === 'How often falls ill' ? str_replace(' yr', ' year', $opt) : $opt }}
                                    </div>
                                    @endforeach
                                </div>
                                <input type="hidden" class="qz-form-field" data-qid="{{ $q->id }}" id="hidChip_{{ $q->id }}" required>
                                <div class="qz-error" id="qzErr_{{ $q->id }}">&#9888;&#xFE0F; This field is required.</div>
                            </div>
                        @endif

                    @else
                        @php
                            $qLowerStr = strtolower($q->question);
                            $isH2 = str_contains($qLowerStr, 'height');
                            $isW2 = str_contains($qLowerStr, 'weight');
                        @endphp

                        @if($isH2)
                            <div class="qz-h-block" id="h_block_{{ $q->id }}">
                                <div class="qz-q-head">
                                    <span class="qz-q-icon" aria-hidden="true">{!! $qzIconSvg($q) !!}</span>
                                    <div class="qz-q-head-text">
                                        <label class="qz-field-label">
                                            {{ $q->question }} <span style="color:#e84040">*</span>
                                        </label>
                                        <div class="qz-h-helper">Enter your current height</div>
                                    </div>
                                </div>

                                <div class="qz-q-body">
                                    <div class="qz-h-row">
                                        <select class="qz-h-field qz-h-select"
                                                id="h_select_{{ $q->id }}"
                                                onchange="qzHeightChanged('{{ $q->id }}', this.value)">
                                        </select>
                                        <select class="qz-h-unit-select"
                                                id="h_unit_select_{{ $q->id }}"
                                                onchange="qzSetHeightMode('{{ $q->id }}', this.value)">
                                            <option value="ft">ft / in</option>
                                            <option value="cm">cm</option>
                                        </select>
                                    </div>

                                    <div class="qz-h-custom-row" id="h_custom_row_{{ $q->id }}" style="margin-top:10px;">
                                        <input type="number" min="30" max="250" step="1"
                                               class="qz-h-custom-single"
                                               id="h_custom_cm_{{ $q->id }}"
                                               placeholder="e.g. 173"
                                               style="display:none;">

                                        <div class="qz-h-ftin-wrap" id="h_custom_ftin_{{ $q->id }}" style="display:none;">
                                            <div class="qz-h-sub">
                                                <span class="qz-h-sub-label">Feet</span>
                                                <input type="number" min="0" max="8" step="1"
                                                       class="qz-h-sub-input"
                                                       id="h_custom_ft_{{ $q->id }}"
                                                       placeholder="5">
                                            </div>
                                            <div class="qz-h-sub">
                                                <span class="qz-h-sub-label">Inches</span>
                                                <input type="number" min="0" max="11" step="1"
                                                       class="qz-h-sub-input"
                                                       id="h_custom_in_{{ $q->id }}"
                                                       placeholder="7">
                                            </div>
                                        </div>

                                        <button type="button"
                                                class="qz-h-custom-apply"
                                                id="h_apply_{{ $q->id }}"
                                                onclick="qzApplyCustomHeight('{{ $q->id }}')">Apply</button>
                                    </div>

                                    <div class="qz-h-warn" id="h_warn_{{ $q->id }}"></div>
                                    <input type="hidden" class="qz-form-field" data-qid="{{ $q->id }}" id="h_hid_{{ $q->id }}" required>
                                    <div class="qz-error" id="qzErr_{{ $q->id }}">&#9888;&#xFE0F; This field is required.</div>
                                </div>
                            </div>

                        @elseif($isW2)
                            <div class="qz-h-block" id="w_block_{{ $q->id }}">
                                <div class="qz-q-head">
                                    <span class="qz-q-icon" aria-hidden="true">{!! $qzIconSvg($q) !!}</span>
                                    <div class="qz-q-head-text">
                                        <label class="qz-field-label">
                                            {{ $q->question }} <span style="color:#e84040">*</span>
                                        </label>
                                        <div class="qz-h-helper">Enter weight in kilograms</div>
                                    </div>
                                </div>

                                <div class="qz-q-body">
                                    <div class="qz-w-wrap">
                                        <input type="number" step="any" min="0"
                                               class="qz-w-input qz-form-field qz-weight-input"
                                               data-qid="{{ $q->id }}"
                                               id="w_val_{{ $q->id }}"
                                               placeholder="e.g. 22"
                                               required>
                                        <span class="qz-w-suffix">kg</span>
                                    </div>
                                    <div class="qz-error" id="qzErr_{{ $q->id }}">&#9888;&#xFE0F; This field is required.</div>
                                </div>
                            </div>

                        @elseif($isFileQ)
                            {{-- Q31 blood report: optional file upload (private disk) --}}
                            <div class="qz-q-head">
                                <span class="qz-q-icon" aria-hidden="true">{!! $qzIconSvg($q) !!}</span>
                                <div class="qz-q-head-text">
                                    <label class="qz-field-label">
                                        {{ $q->question }}
                                        <span class="qz-opt-tag">Optional</span>
                                    </label>
                                </div>
                            </div>
                            <div class="qz-q-body">
                                <div class="qz-file-wrap" id="fileWrap_{{ $q->id }}">
                                    <label class="qz-file-label" for="fileInput_{{ $q->id }}">
                                        <span class="qz-file-icon" aria-hidden="true">📎</span>
                                        <span class="qz-file-hint">{{ $q->options_scale ?? 'PDF, image or Word file' }} — max 5 MB</span>
                                        <input type="file"
                                               id="fileInput_{{ $q->id }}"
                                               class="qz-file-input"
                                               data-qid="{{ $q->id }}"
                                               accept=".pdf,.jpg,.jpeg,.png,.docx"
                                               onchange="qzHandleFileChange('{{ $q->id }}', this)">
                                    </label>
                                    <div class="qz-file-chosen" id="fileChosen_{{ $q->id }}" hidden>
                                        <span class="qz-file-name" id="fileName_{{ $q->id }}"></span>
                                        <button type="button" class="qz-file-remove"
                                                onclick="qzRemoveFile('{{ $q->id }}')"
                                                aria-label="Remove file">✕</button>
                                    </div>
                                    <div class="qz-file-error" id="fileErr_{{ $q->id }}" role="alert"></div>
                                </div>
                                {{-- Hidden value sent in form data; filled by qzHandleFileChange --}}
                                <input type="hidden" class="qz-form-field" data-qid="{{ $q->id }}" id="hidFile_{{ $q->id }}">
                                <div class="qz-error" id="qzErr_{{ $q->id }}">&#9888;&#xFE0F; This field is required.</div>
                            </div>

                        @else
                            <div class="qz-q-head">
                                <span class="qz-q-icon" aria-hidden="true">{!! $qzIconSvg($q) !!}</span>
                                <div class="qz-q-head-text">
                                    <label class="qz-field-label">
                                        {{ $q->question }} <span style="color:#e84040">*</span>
                                    </label>
                                </div>
                            </div>
                            <div class="qz-q-body">
                                <input type="text" class="qz-text-input qz-form-field"
                                       data-qid="{{ $q->id }}" required>
                                <div class="qz-error" id="qzErr_{{ $q->id }}">&#9888;&#xFE0F; This field is required.</div>
                            </div>
                        @endif
                    @endif
                </div>
                @endforeach

                @if($step === $stepCount)
                    @php
                        $qzConsentSvc = app(\App\Services\Nutrition\ParentalConsentService::class);
                        $qzConsentVersion = $qzConsentSvc->currentVersion();
                    @endphp
                    <div class="qz-question-block" style="margin-top: 16px; padding: 16px; border: 1.5px solid #d1fae5; border-radius: 12px; background: #f0fdf4;">
                        <label style="display:flex; align-items:flex-start; gap:10px; cursor:pointer; font-size:0.9rem; color:#1f2937;">
                            <input type="checkbox"
                                   id="qzParentalConsent"
                                   data-consent-version="{{ $qzConsentVersion }}"
                                   style="margin-top:3px; width:18px; height:18px; accent-color:#059669;"
                                   @checked(old('parental_consent'))>
                            <span>
                                <strong>Parental / Legal Guardian Consent (v{{ $qzConsentVersion }}) <span style="color:#e84040">*</span></strong><br>
                                <span style="color:#4b5563; font-size:0.84rem;">{{ $qzConsentSvc->currentText() }}</span>
                            </span>
                        </label>
                        <div class="qz-error" id="qzParentalConsentErr" style="margin-top:8px;">&#9888;&#xFE0F; Please confirm parental consent before submitting.</div>
                    </div>
                @endif

                <div class="qz-step-nav">
                    @if($step > 1)
                        <button class="qz-btn-back" type="button" onclick="qzGo({{ $step }}, {{ $step - 1 }})">&#8592; Back</button>
                    @else
                        <div></div>
                    @endif

                    @if($step < $stepCount)
                        <button class="qz-btn-next" type="button" onclick="qzGo({{ $step }}, {{ $step + 1 }})">Continue &#8594;</button>
                    @else
                        <button class="qz-btn-submit" type="button" id="qzSubmitBtn"
                                data-default-label="{{ isset($skipPayment) && $skipPayment ? 'Submit' : 'Submit & Pay' }}"
                                onclick="qzSubmit(this)">
                            &#10024; {{ isset($skipPayment) && $skipPayment ? 'Submit' : 'Submit & Pay' }}
                        </button>
                    @endif
                </div>
            </div>
            @php $step++; @endphp
            @endforeach

        </div>
    </div>
</div>

<script>
    window.isUserLoggedIn = @json(auth()->check());
    window.loginUrlBase = "{{ route('api.nutrition.questionnaire.checkout.auth') }}";
    window.qzSkipPayment = @json(isset($skipPayment) && $skipPayment);
    window.qzMealPlanBase = "{{ url('/user/pages/nutrition/child/') }}";

    /* ============================================================
       Height state + logic — APPLY FIXED
       ============================================================ */

    const HEIGHT_MIN_CM = 91;
    const HEIGHT_MAX_CM = 213;

    const qzHeightState = {};

    // ---------- helper: pretty label from cm ----------
    function qzFormatHeightCm(cm, mode) {
        if (mode === 'cm') return cm + ' cm';
        const totalIn = Math.round(cm / 2.54);
        const ft = Math.floor(totalIn / 12);
        const inch = totalIn % 12;
        return ft + 'ft ' + inch + 'in (' + cm + 'cm)';
    }

    // ---------- build dropdown options ----------
    function qzBuildHeightOptions(mode) {
        const out = [];
        if (mode === 'cm') {
            for (let cm = HEIGHT_MIN_CM; cm <= HEIGHT_MAX_CM; cm++) {
                out.push({ label: cm + ' cm', cm: cm });
            }
        } else {
            // Iterate by total-inches so each (ft, in) label appears exactly once.
            // cm is derived from the inch value to avoid rounding duplicates.
            const minInches = Math.ceil(HEIGHT_MIN_CM / 2.54);
            const maxInches = Math.floor(HEIGHT_MAX_CM / 2.54);
            for (let totalIn = minInches; totalIn <= maxInches; totalIn++) {
                const ft = Math.floor(totalIn / 12);
                const inch = totalIn % 12;
                const cm = Math.round(totalIn * 2.54);
                out.push({ label: ft + 'ft ' + inch + 'in (' + cm + 'cm)', cm: cm });
            }
        }
        return out;
    }

    function qzRenderHeightDropdown(qid) {
        const sel = document.getElementById('h_select_' + qid);
        const state = qzHeightState[qid];
        if (!sel || !state) return;

        const opts = qzBuildHeightOptions(state.mode);
        sel.innerHTML = '';

        const ph = document.createElement('option');
        ph.value = '';
        ph.textContent = state.mode === 'cm' ? 'Select height (cm)' : 'Select height (ft / in)';
        ph.selected = (state.valueCm == null && !state.customActive);
        sel.appendChild(ph);

        opts.forEach(function (opt) {
            const o = document.createElement('option');
            o.value = opt.cm;
            o.textContent = opt.label;
            if (state.valueCm === opt.cm && !state.customActive) o.selected = true;
            sel.appendChild(o);
        });

        const customOpt = document.createElement('option');
        customOpt.value = '__custom__';
        customOpt.textContent = '✎  Enter manually…';
        if (state.customActive) customOpt.selected = true;
        sel.appendChild(customOpt);
    }

    // ---------- toggle visible fields ----------
    function qzToggleCustomFields(qid, mode) {
        const cmInput = document.getElementById('h_custom_cm_' + qid);
        const ftWrap  = document.getElementById('h_custom_ftin_' + qid);
        if (mode === 'cm') {
            if (cmInput) cmInput.style.display = 'block';
            if (ftWrap)  ftWrap.style.display  = 'none';
        } else {
            if (cmInput) cmInput.style.display = 'none';
            if (ftWrap)  ftWrap.style.display  = 'flex';
        }
    }

    // ---------- dropdown change ----------
    function qzHeightChanged(qid, val) {
        const state = qzHeightState[qid];
        if (!state) return;

        const customRow = document.getElementById('h_custom_row_' + qid);
        const hidEl = document.getElementById('h_hid_' + qid);
        const applyBtn = document.getElementById('h_apply_' + qid);
        const warnEl = document.getElementById('h_warn_' + qid);

        if (val === '__custom__') {
            state.customActive = true;
            state.valueCm = null;
            if (customRow) customRow.classList.add('show');
            qzToggleCustomFields(qid, state.mode);
            if (hidEl) hidEl.value = '';
            if (warnEl) {
                warnEl.classList.remove('show', 'success');
                warnEl.textContent = '';
            }
            if (applyBtn) {
                applyBtn.classList.remove('applied');
                applyBtn.textContent = 'Apply';
            }

            setTimeout(function () {
                const first = state.mode === 'cm'
                    ? document.getElementById('h_custom_cm_' + qid)
                    : document.getElementById('h_custom_ft_' + qid);
                if (first) first.focus();
            }, 30);
            return;
        }

        state.customActive = false;
        if (customRow) customRow.classList.remove('show');
        if (applyBtn) {
            applyBtn.classList.remove('applied');
            applyBtn.textContent = 'Apply';
        }

        const cm = parseInt(val, 10);
        if (isNaN(cm) || val === '') {
            state.valueCm = null;
            if (hidEl) hidEl.value = '';
            return;
        }

        state.valueCm = cm;
        if (typeof hideErr === 'function') hideErr(qid);
        // Simpler: store as ft+in (cm) for ft mode, cm only for cm mode
        if (state.mode === 'cm') {
            hidEl.value = cm + ' cm';
        } else {
            const totalIn = Math.round(cm / 2.54);
            const ft = Math.floor(totalIn / 12);
            const inch = totalIn % 12;
            hidEl.value = ft + 'ft ' + inch + 'in (' + cm + 'cm)';
        }
    }

    // ---------- read manual fields ----------
    function qzReadCustomHeight(qid, mode) {
        if (mode === 'cm') {
            const el = document.getElementById('h_custom_cm_' + qid);
            if (!el) return null;
            const raw = (el.value || '').trim();
            if (raw === '') return null;
            const n = parseFloat(raw);
            if (isNaN(n) || n < 30 || n > 250) return null;
            return Math.round(n);
        } else {
            const ftEl = document.getElementById('h_custom_ft_' + qid);
            const inEl = document.getElementById('h_custom_in_' + qid);
            if (!ftEl || !inEl) return null;

            const ftRaw = (ftEl.value || '').trim();
            const inRaw = (inEl.value || '').trim();
            if (ftRaw === '' && inRaw === '') return null;

            const ft = ftRaw !== '' ? parseInt(ftRaw, 10) : 0;
            const inch = inRaw !== '' ? parseInt(inRaw, 10) : 0;

            if (isNaN(ft) || ft < 0 || ft > 8) return null;
            if (isNaN(inch) || inch < 0 || inch > 11) return null;

            const totalIn = ft * 12 + inch;
            const cm = Math.round(totalIn * 2.54);
            if (cm < HEIGHT_MIN_CM - 5 || cm > HEIGHT_MAX_CM + 5) return null;
            return cm;
        }
    }

    // ---------- APPLY ----------
    function qzApplyCustomHeight(qid) {
        const state = qzHeightState[qid];
        if (!state) return;

        const hidEl = document.getElementById('h_hid_' + qid);
        const warnEl = document.getElementById('h_warn_' + qid);
        const applyBtn = document.getElementById('h_apply_' + qid);

        const cm = qzReadCustomHeight(qid, state.mode);

        if (cm == null) {
            state.valueCm = null;
            if (hidEl) hidEl.value = '';
            if (warnEl) {
                warnEl.classList.remove('success');
                warnEl.textContent = state.mode === 'cm'
                    ? 'Please enter a valid height like 173 cm.'
                    : 'Please enter valid feet (0–8) and inches (0–11).';
                warnEl.classList.add('show');
            }
            if (applyBtn) {
                applyBtn.classList.remove('applied');
                applyBtn.textContent = 'Apply';
            }
            return;
        }

        // SUCCESS
        state.valueCm = cm;
        if (typeof hideErr === 'function') hideErr(qid);
        if (state.mode === 'cm') {
            if (hidEl) hidEl.value = cm + ' cm';
        } else {
            const totalIn = Math.round(cm / 2.54);
            const ft = Math.floor(totalIn / 12);
            const inch = totalIn % 12;
            if (hidEl) hidEl.value = ft + 'ft ' + inch + 'in (' + cm + 'cm)';
        }

        // Visual feedback
        if (warnEl) {
            warnEl.classList.remove('show');
            warnEl.classList.add('success');
            warnEl.textContent = 'Height applied: ' + qzFormatHeightCm(cm, state.mode)
                + (state.mode === 'ft' ? ' (' + cm + ' cm)' : '');
            warnEl.classList.add('show');
            setTimeout(function () {
                warnEl.classList.remove('show', 'success');
                warnEl.textContent = '';
            }, 2400);
        }
        if (applyBtn) {
            applyBtn.classList.add('applied');
            applyBtn.textContent = 'Applied ✓';
            setTimeout(function () {
                applyBtn.classList.remove('applied');
                applyBtn.textContent = 'Apply';
            }, 2400);
        }
    }

    // ---------- live update while typing (optional) ----------
    function qzUpdateHeightSuggestion(qid) {
        // Intentionally left as a no-op hook for future live preview.
        // Actual value is applied only when user clicks Apply.
    }

    // ---------- unit switch ----------
    function qzSetHeightMode(qid, mode) {
        const state = qzHeightState[qid];
        if (!state) return;

        state.mode = mode;
        qzRenderHeightDropdown(qid);

        if (state.customActive) {
            qzToggleCustomFields(qid, mode);
        }

        const hidEl = document.getElementById('h_hid_' + qid);
        if (state.valueCm != null) {
            if (mode === 'cm') {
                if (hidEl) hidEl.value = state.valueCm + ' cm';
            } else {
                const totalIn = Math.round(state.valueCm / 2.54);
                const ft = Math.floor(totalIn / 12);
                const inch = totalIn % 12;
                if (hidEl) hidEl.value = ft + 'ft ' + inch + 'in (' + state.valueCm + 'cm)';
            }
        }
    }

    // ---------- init ----------
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[id^="h_hid_"]').forEach(function (hidEl) {
            const qid = hidEl.id.replace('h_hid_', '');
            qzHeightState[qid] = { mode: 'ft', valueCm: null, customActive: false };
            qzRenderHeightDropdown(qid);
        });

        // Enter key in custom inputs = click Apply
        document.querySelectorAll('.qz-h-custom-row input').forEach(function (inp) {
            inp.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    const row = inp.closest('.qz-h-custom-row');
                    if (!row) return;
                    const qid = row.id.replace('h_custom_row_', '');
                    qzApplyCustomHeight(qid);
                }
            });
        });
    });
</script>

<script>
/* ==========================================================================
   C7-FIX-A: Q32 periods visibility — show only when gender is Girl.
   - Stores the original `required` state on first call so it can be restored.
   - Removes `required` and clears the hidden field when the block is hidden.
   - qzGo/qzSubmit in questionnaire.js already skip fields in display:none
     blocks via qzFieldIsHidden(), so this is a defence-in-depth measure.
   ========================================================================== */
function qzUpdatePeriodsVisibility(genderVal) {
    var gender = (genderVal || '').trim().toLowerCase();
    var periodsBlocks = document.querySelectorAll('[data-qz-periods-question]');
    periodsBlocks.forEach(function (block) {
        var fields = block.querySelectorAll('.qz-form-field');

        if (gender === 'girl') {
            block.style.display = '';
            // Restore original required state if previously stored
            fields.forEach(function (f) {
                if (f.dataset.qzWasRequired === 'true') {
                    f.required = true;
                }
            });
        } else {
            block.style.display = 'none';
            // Store original required state once, then remove it
            fields.forEach(function (f) {
                if (f.dataset.qzWasRequired === undefined) {
                    f.dataset.qzWasRequired = f.required ? 'true' : 'false';
                }
                f.required = false;
                f.value = '';
                // Deselect any chip
            });
            block.querySelectorAll('.qz-choice-chip.selected').forEach(function (chip) {
                chip.classList.remove('selected');
            });
            block.querySelectorAll('.qz-diag-followup').forEach(function (wrap) {
                wrap.classList.remove('show');
            });
            block.querySelectorAll('input[type="number"]').forEach(function (inp) {
                inp.value = '';
            });
        }
    });
}

/* ==========================================================================
   C7-FIX-C: Exclusive chip logic is now inside qzSelectChip in questionnaire.js.
   The inline wrapper was removed because questionnaire.js is loaded AFTER this
   script block, so any wrapper here would either wrap undefined or be
   overwritten when questionnaire.js defines qzSelectChip authoritatively.
   ========================================================================== */

/* ==========================================================================
   C7: Q31 file upload handling
   ========================================================================== */

/** Allowed MIME types for blood report upload — validated server-side too. */
var QZ_BLOOD_REPORT_ALLOWED_EXTS = ['pdf', 'jpg', 'jpeg', 'png', 'docx'];
var QZ_BLOOD_REPORT_MAX_BYTES = 5 * 1024 * 1024; // 5 MB placeholder — owner to confirm

function qzHandleFileChange(qid, input) {
    var errEl    = document.getElementById('fileErr_' + qid);
    var nameEl   = document.getElementById('fileName_' + qid);
    var chosenEl = document.getElementById('fileChosen_' + qid);
    var hidEl    = document.getElementById('hidFile_' + qid);

    if (errEl)    errEl.textContent = '';
    if (chosenEl) chosenEl.hidden = true;
    if (hidEl)    hidEl.value = '';

    var file = input.files && input.files[0];
    if (!file) return;

    // Extension check (client-side hint; real MIME check is server-side)
    var ext = (file.name.split('.').pop() || '').toLowerCase();
    if (!QZ_BLOOD_REPORT_ALLOWED_EXTS.includes(ext)) {
        if (errEl) errEl.textContent = 'Only PDF, JPG, PNG, or DOCX files are allowed. This file type is not accepted.';
        input.value = '';
        return;
    }
    // Size check
    if (file.size > QZ_BLOOD_REPORT_MAX_BYTES) {
        if (errEl) errEl.textContent = 'File is too large. Maximum size is 5 MB.';
        input.value = '';
        return;
    }

    // Show chosen file name + remove button
    if (nameEl)   nameEl.textContent = file.name;
    if (chosenEl) chosenEl.hidden = false;
    // Store the file reference in the hidden field's dataset so qzSubmit can retrieve it
    if (hidEl) {
        hidEl.value = '__file_pending__'; // non-empty so the step validator passes
        hidEl.dataset.pendingFile = '1';
    }
}

function qzRemoveFile(qid) {
    var input    = document.getElementById('fileInput_' + qid);
    var chosenEl = document.getElementById('fileChosen_' + qid);
    var hidEl    = document.getElementById('hidFile_' + qid);
    var errEl    = document.getElementById('fileErr_' + qid);

    if (input)    { input.value = ''; }
    if (chosenEl) chosenEl.hidden = true;
    if (hidEl)    { hidEl.value = ''; delete hidEl.dataset.pendingFile; }
    if (errEl)    errEl.textContent = '';
}

/* On submit, questionnaire.js detects the pending file via qzFindChosenFile()
   and builds a FormData payload automatically (C7-FIX-B).
   The qzBuildFormDataHook approach is no longer needed.               */
</script>
<script src="https://sdk.cashfree.com/js/v3/cashfree.js"></script>
<script>
    window.nutribuddyConfig = window.nutribuddyConfig || {};
    window.nutribuddyConfig.cashfreeEnv = '{{ config("services.cashfree.env", "sandbox") }}';
</script>
<script src="{{ asset('js/questionnaire.js') }}?v={{ filemtime(public_path('js/questionnaire.js')) }}"></script>
@endsection
