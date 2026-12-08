@extends('layouts.admin')

@php($title = $isSuperAdmin ? 'All Nutrition Leads' : 'My Nutrition Leads')
@php($subTitle = $isSuperAdmin ? 'All customers awaiting diet-chart review' : 'Assigned customers awaiting diet-chart review')

@push('styles')
<link rel="stylesheet" href="{{ asset('css/nutrition-leads.css') }}">
@endpush

@push('scripts')
<script src="{{ asset('js/nutritionist-queue.js') }}" defer></script>
@endpush

@section('content')
@include('admin.nutrition.partials.subnav')

<div class="card nutrition-leads-card border-0 radius-16 shadow-sm">
    <div class="card-header bg-base border-bottom py-16 px-24 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="card-title mb-1">{{ $isSuperAdmin ? 'All Nutrition Review Leads' : 'My Assigned Nutrition Leads' }}</h5>
            <small class="text-secondary-light">Open a lead to inspect clinical flags, review meals week-by-week, and publish approved diet charts.</small>
        </div>
        <div class="d-flex flex-wrap gap-1">
            @foreach (['' => 'All', 'new' => 'New', 'assigned' => 'Assigned', 'awaiting_review' => 'Awaiting Review', 'completed' => 'Completed'] as $sVal => $sLabel)
                <button type="button" class="btn btn-sm btn-outline-secondary rounded-pill" onclick="document.getElementById('queueStatusFilter').value='{{ $sVal }}';document.getElementById('queueStatusFilter').dispatchEvent(new Event('change'));">
                    {{ $sLabel }}
                </button>
            @endforeach
        </div>
    </div>
    <div class="card-body p-24">
        <div class="row g-3 align-items-end mb-4" id="queueFilters">
            <div class="col-sm-6 col-lg-3">
                <label for="queueStatusFilter" class="form-label">Lead status</label>
                <select id="queueStatusFilter" class="form-select" data-queue-filter="status">
                    <option value="">All statuses</option>
                    @foreach (['new', 'assigned', 'awaiting_review', 'completed'] as $status)
                        <option value="{{ $status }}">{{ ucfirst(str_replace('_', ' ', $status)) }}</option>
                    @endforeach
                </select>
            </div>
            @if ($isSuperAdmin)
                <div class="col-sm-6 col-lg-3">
                    <label for="queueAssigneeFilter" class="form-label">Assigned nutritionist</label>
                    <select id="queueAssigneeFilter" class="form-select" data-queue-filter="assigned_to">
                        <option value="">All nutritionists</option>
                        <option value="unassigned">Unassigned</option>
                        @foreach ($nutritionists as $nutritionist)
                            <option value="{{ $nutritionist->id }}">{{ $nutritionist->name }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="col-sm-6 col-lg-2">
                <label for="queueStartDate" class="form-label">Assigned from</label>
                <input type="date" id="queueStartDate" class="form-control" data-queue-filter="date_from">
            </div>
            <div class="col-sm-6 col-lg-2">
                <label for="queueEndDate" class="form-label">Assigned to</label>
                <input type="date" id="queueEndDate" class="form-control" data-queue-filter="date_to">
            </div>
            <div class="col-sm-6 col-lg-2">
                <button type="button" class="btn btn-outline-secondary w-100" data-clear-queue-filters>Clear filters</button>
            </div>
        </div>

        <div class="table-responsive">
            <table
                class="table align-middle w-100"
                id="nutritionistQueueTable"
                data-source="{{ route('admin.nutrition.lead-queue.data') }}"
                data-review-base="{{ route('admin.nutrition.lead-queue.index') }}"
                data-super-admin="{{ $isSuperAdmin ? 'true' : 'false' }}"
            >
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>Child</th>
                        <th>Plan</th>
                        <th>Assigned</th>
                        <th>Status</th>
                        <th>Review</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>
@endsection
