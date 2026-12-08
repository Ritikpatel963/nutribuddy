@extends('layouts.admin')

@php
    $title = 'Nutrition Questions';
    $subTitle = 'Diet Chart / Questionnaire Master List';
@endphp

@section('content')
    @include('admin.nutrition.partials.subnav')

    <div class="card border-0 radius-16 shadow-sm">
        <div class="card-header bg-base border-bottom py-16 px-24 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h5 class="card-title mb-1">Nutrition Questions</h5>
                <small class="text-secondary-light">Paginated master list of pediatric assessment questions across Basic, Plus, Pro &amp; Premium plans.</small>
            </div>
            @can('manage diet chart', 'admin')
                <a href="{{ route('admin.nutrition.questions.create') }}" class="btn btn-primary-600 d-inline-flex align-items-center gap-2">
                    <iconify-icon icon="lucide:plus-circle" class="text-lg"></iconify-icon>
                    Add Question
                </a>
            @endcan
        </div>

        <div class="card-body p-24">
            <div class="d-flex flex-wrap gap-2 mb-16">
                @php
                    $tiers = ['all' => 'All Questions', '1 Basic' => '1 Basic', '2 Plus' => '2 Plus', '3 Pro' => '3 Pro', '4 Premium' => '4 Premium'];
                @endphp
                @foreach ($tiers as $tierKey => $tierLabel)
                    @php
                        $cnt = $tierKey === 'all' ? $totalQuestions : (int) ($tierCounts[$tierKey] ?? 0);
                    @endphp
                    <a href="{{ route('admin.nutrition.questions.index', array_filter(['tier' => $tierKey, 'section' => $selectedSection ?: null, 'search' => $search ?: null])) }}"
                       class="btn btn-sm rounded-pill {{ $selectedTier === $tierKey ? 'btn-primary-600' : 'btn-outline-secondary' }}">
                        {{ $tierLabel }} ({{ $cnt }})
                    </a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('admin.nutrition.questions.index') }}" class="row g-3 align-items-end mb-20">
                <input type="hidden" name="tier" value="{{ $selectedTier }}">
                <div class="col-lg-5 col-md-6">
                    <label class="form-label text-xs fw-semibold text-uppercase text-secondary-light">Search Question / Clinical Reason</label>
                    <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="e.g. Height, Allergies, Iron...">
                </div>
                <div class="col-lg-4 col-md-6">
                    <label class="form-label text-xs fw-semibold text-uppercase text-secondary-light">Section</label>
                    <select name="section" class="form-select">
                        <option value="">All Sections</option>
                        @foreach ($sections as $sec)
                            <option value="{{ $sec }}" @selected($selectedSection === $sec)>{{ $sec }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-3 col-md-12 d-flex gap-2">
                    <button type="submit" class="btn btn-primary-600 w-100">Filter</button>
                    <a href="{{ route('admin.nutrition.questions.index') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>

            @if ($questions->isEmpty())
                <div class="text-center p-5 text-secondary-light">
                    <p class="mb-0">No nutrition questions match your selected filters.</p>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table bordered-table table-hover align-middle mb-0">
                        <thead>
                            <tr>
                                <th style="width:65px;">#</th>
                                <th>Plan Tier &amp; Section</th>
                                <th>Question &amp; Clinical Reason</th>
                                <th>Type</th>
                                <th>Scale / Options</th>
                                <th>Condition</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($questions as $question)
                                <tr>
                                    <td class="fw-bold text-secondary-light">{{ $question->sort_order }}</td>
                                    <td>
                                        <span class="badge bg-primary-50 text-primary-600">{{ $question->model ?: 'General' }}</span>
                                        <div><small class="text-secondary-light">{{ $question->section }}</small></div>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark">{{ $question->question }}</div>
                                        @if ($question->clinical_reason)
                                            <small class="text-secondary-light">{{ \Illuminate\Support\Str::limit($question->clinical_reason, 70) }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge bg-secondary-focus text-secondary-main">{{ $question->answer_type }}</span>
                                        <div>
                                            <small class="{{ $question->is_optional ? 'text-secondary-light' : 'text-danger-main fw-semibold' }}">
                                                {{ $question->is_optional ? 'Optional' : 'Required' }}
                                            </small>
                                        </div>
                                    </td>
                                    <td class="small">{{ \Illuminate\Support\Str::limit(str_replace('Few times a yr', 'Few times a year', (string) $question->options_scale), 45) ?: '—' }}</td>
                                    <td>
                                        @if ($question->only_ask_if && strtolower((string) $question->only_ask_if) !== 'always')
                                            <span class="badge bg-info-focus text-info-main">{{ \Illuminate\Support\Str::limit($question->only_ask_if, 32) }}</span>
                                        @else
                                            <span class="text-secondary-light small">Always</span>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        @can('manage diet chart', 'admin')
                                            <a href="{{ route('admin.nutrition.questions.edit', $question->id) }}" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1">
                                                <iconify-icon icon="lucide:edit-2"></iconify-icon> Edit
                                            </a>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="mt-20">
                    {{ $questions->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
