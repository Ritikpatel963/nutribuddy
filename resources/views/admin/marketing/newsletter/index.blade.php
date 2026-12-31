@extends('layouts.admin')
@php
    $title = 'Newsletter Subscribers';
    $subTitle = 'CRM / Newsletter';
    $hasFilters = request()->anyFilled(['search', 'status', 'source']);
@endphp

@section('content')
    {{-- Compact KPI strip --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">Total Subscribers</div>
                        <h5 class="mb-0 fw-bold text-dark">{{ number_format((int) ($summary->total ?? 0)) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-primary-100 text-primary-600 d-inline-flex align-items-center justify-content-center flex-shrink-0">
                        <iconify-icon icon="solar:letter-bold" class="text-xl"></iconify-icon>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">Subscribed</div>
                        <h5 class="mb-0 fw-bold text-success-600">{{ number_format((int) ($summary->subscribed_count ?? 0)) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-success-100 text-success-600 d-inline-flex align-items-center justify-content-center flex-shrink-0">
                        <iconify-icon icon="solar:check-circle-bold" class="text-xl"></iconify-icon>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">Unsubscribed</div>
                        <h5 class="mb-0 fw-bold text-danger-600">{{ number_format((int) ($summary->unsubscribed_count ?? 0)) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-danger-100 text-danger-600 d-inline-flex align-items-center justify-content-center flex-shrink-0">
                        <iconify-icon icon="solar:close-circle-bold" class="text-xl"></iconify-icon>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">Joined (30d)</div>
                        <h5 class="mb-0 fw-bold text-info-600">{{ number_format((int) ($summary->recent_count ?? 0)) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-info-100 text-info-600 d-inline-flex align-items-center justify-content-center flex-shrink-0">
                        <iconify-icon icon="solar:graph-up-bold" class="text-xl"></iconify-icon>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="card border">
        <div class="card-header bg-base border-bottom py-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h5 class="card-title mb-0">Newsletter Subscribers</h5>
                    <span class="text-xs text-secondary-light">Showing {{ $subscribers->firstItem() ?? 0 }}–{{ $subscribers->lastItem() ?? 0 }} of {{ $subscribers->total() }}</span>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <button type="button" class="btn btn-sm btn-primary-600 radius-8 d-inline-flex align-items-center gap-1"
                        data-bs-toggle="modal" data-bs-target="#addSubscriberModal">
                        <iconify-icon icon="lucide:plus"></iconify-icon> Add Subscriber
                    </button>
                    <a href="{{ route('admin.ecommerce.newsletter.export', ['status' => 'subscribed']) }}"
                        class="btn btn-sm btn-outline-success-600 radius-8 d-inline-flex align-items-center gap-1">
                        <iconify-icon icon="lucide:download"></iconify-icon> Export Active
                    </a>
                    <a href="{{ route('admin.ecommerce.newsletter.export') }}"
                        class="btn btn-sm btn-outline-secondary radius-8 d-inline-flex align-items-center gap-1">
                        <iconify-icon icon="lucide:file-down"></iconify-icon> Export All
                    </a>
                </div>
            </div>

            <form method="GET" action="{{ route('admin.ecommerce.newsletter.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-5 col-xl-4">
                    <label class="form-label text-xs text-secondary-light mb-1">Search</label>
                    <input type="search" name="search" value="{{ request('search') }}" class="form-control form-control-sm"
                        placeholder="Email or name...">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label text-xs text-secondary-light mb-1">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Statuses</option>
                        <option value="subscribed" @selected(request('status') === 'subscribed')>Subscribed</option>
                        <option value="unsubscribed" @selected(request('status') === 'unsubscribed')>Unsubscribed</option>
                    </select>
                </div>
                <div class="col-6 col-md-2 col-xl-2">
                    <label class="form-label text-xs text-secondary-light mb-1">Source</label>
                    <select name="source" class="form-select form-select-sm">
                        <option value="">All Sources</option>
                        @foreach ($sources as $src)
                            <option value="{{ $src }}" @selected(request('source') === $src)>{{ ucfirst(str_replace('_', ' ', $src)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2 col-xl-2">
                    <label class="form-label text-xs text-secondary-light mb-1">Rows</label>
                    <select name="per_page" class="form-select form-select-sm">
                        @foreach ([10, 15, 25, 50] as $size)
                            <option value="{{ $size }}" @selected(($perPage ?? 15) === $size)>{{ $size }} / page</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-12 col-xl-2 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary-600 radius-8 flex-grow-1">Apply</button>
                    @if ($hasFilters)
                        <a href="{{ route('admin.ecommerce.newsletter.index') }}" class="btn btn-sm btn-outline-secondary radius-8">Reset</a>
                    @endif
                </div>
            </form>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table bordered-table table-hover align-middle mb-0 w-100" id="newsletterTable">
                    <thead>
                        <tr>
                            <th style="min-width: 240px;">Subscriber</th>
                            <th style="width: 135px;">Status</th>
                            <th style="width: 140px;">Source</th>
                            <th style="width: 135px;">Joined At</th>
                            <th class="text-end" style="width: 150px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($subscribers as $subscriber)
                            <tr>
                                <td>
                                    <div class="text-sm fw-semibold text-dark text-truncate" style="max-width: 280px;">{{ $subscriber->email }}</div>
                                    <div class="text-xs text-secondary-light">{{ $subscriber->name ?: 'No Name' }}</div>
                                </td>
                                <td>
                                    @if ($subscriber->status === 'subscribed')
                                        <span class="badge bg-success-100 text-success-600 px-2 py-1 text-xs">Subscribed</span>
                                    @else
                                        <span class="badge bg-danger-100 text-danger-600 px-2 py-1 text-xs">Unsubscribed</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge bg-info-100 text-info-600 px-2 py-1 text-xs">
                                        {{ ucfirst(str_replace('_', ' ', $subscriber->source ?: 'manual')) }}
                                    </span>
                                </td>
                                <td class="text-xs text-secondary-light text-nowrap" data-order="{{ optional($subscriber->created_at)->timestamp ?? 0 }}">
                                    {{ optional($subscriber->created_at)->format('d M Y') ?? '—' }}
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                        <button type="button"
                                            class="btn btn-sm btn-outline-success-600 radius-8 d-inline-flex align-items-center gap-1 px-2"
                                            data-bs-toggle="modal"
                                            data-bs-target="#editSubscriberModal"
                                            data-email="{{ $subscriber->email }}"
                                            data-status="{{ $subscriber->status }}"
                                            data-action="{{ route('admin.ecommerce.newsletter.update', $subscriber) }}">
                                            <iconify-icon icon="lucide:edit"></iconify-icon> Edit
                                        </button>
                                        <form method="POST" action="{{ route('admin.ecommerce.newsletter.destroy', $subscriber) }}" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                class="btn btn-sm btn-outline-danger-600 radius-8 d-inline-flex align-items-center px-2"
                                                title="Delete subscriber"
                                                aria-label="Delete subscriber"
                                                onclick="return confirm('Delete this subscriber?')">
                                                <iconify-icon icon="mingcute:delete-2-line"></iconify-icon>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if ($subscribers->hasPages())
            <div class="card-footer bg-base border-top py-3 px-4">
                @include('admin.partials.pagination', ['items' => $subscribers])
            </div>
        @endif
    </div>

    {{-- Add Subscriber Modal --}}
    <div class="modal fade" id="addSubscriberModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <form method="POST" action="{{ route('admin.ecommerce.newsletter.store') }}" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h6 class="modal-title">Add Subscriber</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label text-sm fw-semibold">Email *</label>
                        <input type="email" name="email" class="form-control" placeholder="parent@example.com" required>
                    </div>
                    <div class="mb-0">
                        <label class="form-label text-sm fw-semibold">Status *</label>
                        <select name="status" class="form-select" required>
                            <option value="subscribed">Subscribed</option>
                            <option value="unsubscribed">Unsubscribed</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary radius-8" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary-600 radius-8">Add</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Edit Subscriber Modal --}}
    <div class="modal fade" id="editSubscriberModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <form id="editSubscriberForm" method="POST" class="modal-content">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h6 class="modal-title">Edit Subscriber</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="text-xs text-secondary-light mb-3 text-break" id="editSubscriberEmail"></div>
                    <div class="mb-0">
                        <label class="form-label text-sm fw-semibold">Status *</label>
                        <select name="status" id="edit_status" class="form-select" required>
                            <option value="subscribed">Subscribed</option>
                            <option value="unsubscribed">Unsubscribed</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary radius-8" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary-600 radius-8">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <style>
        #newsletterTable_wrapper .dt-layout-row:first-child,
        #newsletterTable_wrapper .dt-layout-row:last-child {
            display: none;
        }
        #newsletterTable thead th {
            white-space: nowrap;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        #newsletterTable tbody td {
            padding-top: 10px;
            padding-bottom: 10px;
        }
    </style>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                if (window.jQuery && jQuery.fn.DataTable && document.getElementById('newsletterTable')) {
                    jQuery('#newsletterTable').DataTable({
                        paging: false,
                        searching: false,
                        info: false,
                        autoWidth: false,
                        order: [[3, 'desc']],
                        columnDefs: [{ orderable: false, targets: [4] }],
                        language: { emptyTable: 'No subscribers found matching your filters.' }
                    });
                }

                const editModal = document.getElementById('editSubscriberModal');
                if (editModal) {
                    editModal.addEventListener('show.bs.modal', function(event) {
                        const btn = event.relatedTarget;
                        if (!btn) return;
                        editModal.querySelector('#editSubscriberForm').setAttribute('action', btn.dataset.action || '#');
                        editModal.querySelector('#editSubscriberEmail').textContent = btn.dataset.email || '';
                        editModal.querySelector('#edit_status').value = btn.dataset.status || 'subscribed';
                    });
                }
            });
        </script>
    @endpush
@endsection
