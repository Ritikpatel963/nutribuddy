@extends('layouts.admin')
@php
    $title    = 'Diet Data Access & Deletion Log';
    $subTitle = 'System / Audit Log / Diet Governance';
@endphp
@section('content')

    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-20">
        <div>
            <h5 class="mb-1">Pediatric Diet Chart Access &amp; Erasure Audit</h5>
            <p class="text-secondary-light mb-0 small">Tracks every view, PDF download, blood-report access, data export, and parental deletion request.</p>
        </div>
        <a href="{{ route('admin.system.audit-log.index') }}" class="btn btn-outline-secondary">Back to General Audit Log</a>
    </div>

    <div class="card border-0 radius-12 mb-24">
        <div class="card-body p-24">
            <form method="GET" action="{{ route('admin.system.audit-log.diet-access') }}" class="row g-3 align-items-end">
                <div class="col-md-3">
                    <label class="form-label">Action</label>
                    <select name="action" class="form-select">
                        <option value="">All Actions</option>
                        @foreach ($actions as $action)
                            <option value="{{ $action }}" @selected(request('action') === $action)>{{ $action }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Actor Guard</label>
                    <select name="actor_guard" class="form-select">
                        <option value="">All</option>
                        @foreach (['admin', 'web', 'system'] as $guardOpt)
                            <option value="{{ $guardOpt }}" @selected(request('actor_guard') === $guardOpt)>{{ ucfirst($guardOpt) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">Child ID</label>
                    <input type="number" name="child_id" class="form-control" value="{{ request('child_id') }}" placeholder="e.g. 12">
                </div>
                <div class="col-md-4 d-flex gap-2">
                    <button class="btn btn-primary" type="submit">Filter</button>
                    <a href="{{ route('admin.system.audit-log.diet-access') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card basic-data-table mb-24">
        <div class="card-header border-bottom bg-base py-16 px-24">
            <h6 class="text-lg fw-semibold mb-0">Data Access Events ({{ $accessLogs->total() }})</h6>
        </div>
        <div class="card-body p-24">
            <div class="table-responsive">
                <table class="table bordered-table mb-0">
                    <thead>
                        <tr>
                            <th>When</th>
                            <th>Actor</th>
                            <th>Guard</th>
                            <th>Action</th>
                            <th>Subject</th>
                            <th>Child ID</th>
                            <th>Parent</th>
                            <th>IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($accessLogs as $entry)
                            <tr>
                                <td class="small">{{ $entry->created_at?->format('d M Y, H:i:s') ?? '—' }}</td>
                                <td>{{ $entry->actor?->name ?? $entry->actor_name ?? 'System' }}</td>
                                <td><span class="badge bg-neutral-100 text-secondary">{{ $entry->actor_guard }}</span></td>
                                <td><code>{{ $entry->action }}</code></td>
                                <td class="small">{{ $entry->subject_type }} #{{ $entry->subject_id ?? '—' }}</td>
                                <td>{{ $entry->child_id ?? '—' }}</td>
                                <td class="small">{{ $entry->parentUser?->name ?? ($entry->parent_user_id ? 'User #' . $entry->parent_user_id : '—') }}</td>
                                <td class="small text-secondary">{{ $entry->ip_address ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-secondary py-4">No diet data access events logged yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">
                {{ $accessLogs->links() }}
            </div>
        </div>
    </div>

    <div class="card basic-data-table">
        <div class="card-header border-bottom bg-base py-16 px-24">
            <h6 class="text-lg fw-semibold mb-0">Recent Child Data Deletion Requests</h6>
        </div>
        <div class="card-body p-24">
            <div class="table-responsive">
                <table class="table bordered-table mb-0">
                    <thead>
                        <tr>
                            <th>Requested At</th>
                            <th>Parent</th>
                            <th>Child Name (Snapshot)</th>
                            <th>Status</th>
                            <th>Processed By</th>
                            <th>Reason</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($deletionRequests as $delReq)
                            <tr>
                                <td class="small">{{ $delReq->requested_at?->format('d M Y, H:i') ?? '—' }}</td>
                                <td class="small">{{ $delReq->user?->name ?? 'User #' . $delReq->user_id }}</td>
                                <td>{{ $delReq->child_name_snapshot ?: '—' }}</td>
                                <td><span class="badge bg-success-focus text-success-main">{{ ucfirst($delReq->status) }}</span></td>
                                <td class="small">{{ $delReq->processedBy?->name ?? 'Self-Service' }}</td>
                                <td class="small">{{ $delReq->reason ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-secondary py-4">No child data deletion requests recorded.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

@endsection
