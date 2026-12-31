@extends('layouts.admin')
@php
    $title = 'Contact Leads';
    $subTitle = 'CRM / Contact Leads';
    $hasFilters = request()->anyFilled(['search', 'status', 'assigned_to']);
@endphp

@section('content')
    {{-- Compact KPI strip --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">Total Leads</div>
                        <h5 class="mb-0 fw-bold text-dark">{{ number_format((int) ($summary->total ?? 0)) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-primary-100 text-primary-600 d-inline-flex align-items-center justify-content-center flex-shrink-0">
                        <iconify-icon icon="solar:user-speak-rounded-bold" class="text-xl"></iconify-icon>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">New</div>
                        <h5 class="mb-0 fw-bold text-info-600">{{ number_format((int) ($summary->new_count ?? 0)) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-info-100 text-info-600 d-inline-flex align-items-center justify-content-center flex-shrink-0">
                        <iconify-icon icon="solar:inbox-unread-bold" class="text-xl"></iconify-icon>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">In Progress</div>
                        <h5 class="mb-0 fw-bold text-warning-600">{{ number_format((int) ($summary->in_progress_count ?? 0)) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-warning-100 text-warning-600 d-inline-flex align-items-center justify-content-center flex-shrink-0">
                        <iconify-icon icon="solar:clock-circle-bold" class="text-xl"></iconify-icon>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">Closed</div>
                        <h5 class="mb-0 fw-bold text-success-600">{{ number_format((int) ($summary->closed_count ?? 0)) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-success-100 text-success-600 d-inline-flex align-items-center justify-content-center flex-shrink-0">
                        <iconify-icon icon="solar:check-circle-bold" class="text-xl"></iconify-icon>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="card border">
        <div class="card-header bg-base border-bottom py-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h5 class="card-title mb-0">Contact Leads</h5>
                    <span class="text-xs text-secondary-light">Click <strong>View</strong> to read the full message, assign an owner, and update status.</span>
                </div>
                <span class="badge bg-neutral-100 text-dark border px-3 py-2 text-xs fw-semibold">
                    Showing {{ $leads->firstItem() ?? 0 }}–{{ $leads->lastItem() ?? 0 }} of {{ $leads->total() }}
                </span>
            </div>

            <form method="GET" action="{{ route('admin.ecommerce.contact-leads.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-5 col-xl-4">
                    <label class="form-label text-xs text-secondary-light mb-1">Search</label>
                    <input type="search" name="search" value="{{ request('search') }}" class="form-control form-control-sm"
                        placeholder="Name, email, phone, subject...">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label text-xs text-secondary-light mb-1">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Statuses</option>
                        <option value="new" @selected(request('status') === 'new')>New</option>
                        <option value="in_progress" @selected(request('status') === 'in_progress')>In Progress</option>
                        <option value="closed" @selected(request('status') === 'closed')>Closed</option>
                    </select>
                </div>
                <div class="col-6 col-md-2 col-xl-2">
                    <label class="form-label text-xs text-secondary-light mb-1">Assignee</label>
                    <select name="assigned_to" class="form-select form-select-sm">
                        <option value="">All Owners</option>
                        <option value="unassigned" @selected(request('assigned_to') === 'unassigned')>Unassigned</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}" @selected((string) request('assigned_to') === (string) $user->id)>{{ $user->name }}</option>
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
                        <a href="{{ route('admin.ecommerce.contact-leads.index') }}" class="btn btn-sm btn-outline-secondary radius-8">Reset</a>
                    @endif
                </div>
            </form>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table bordered-table table-hover align-middle mb-0 w-100" id="contactLeadsTable">
                    <thead>
                        <tr>
                            <th style="min-width: 190px;">Lead</th>
                            <th style="min-width: 190px;">Contact Info</th>
                            <th style="width: 120px;">Status</th>
                            <th style="width: 145px;">Assignee</th>
                            <th style="width: 140px;">Received</th>
                            <th class="text-end" style="width: 165px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($leads as $lead)
                            @php
                                $statusClass = match(strtolower((string) $lead->status)) {
                                    'new' => 'info',
                                    'in_progress' => 'warning',
                                    'closed' => 'success',
                                    default => 'secondary'
                                };
                            @endphp
                            <tr>
                                <td>
                                    <div class="text-sm fw-bold text-dark text-truncate" style="max-width: 210px;">{{ $lead->name }}</div>
                                    <div class="text-xs text-secondary-light text-truncate" style="max-width: 210px;" title="{{ $lead->subject ?? '' }}">
                                        {{ $lead->subject ?: 'No Subject' }}
                                    </div>
                                </td>
                                <td>
                                    <div class="text-sm text-dark fw-medium text-truncate" style="max-width: 200px;">{{ $lead->email }}</div>
                                    <div class="text-xs text-secondary-light">{{ $lead->phone ?: 'No Phone' }}</div>
                                </td>
                                <td>
                                    <span class="badge bg-{{ $statusClass }}-100 text-{{ $statusClass }}-600 px-2 py-1 text-xs text-nowrap">
                                        {{ str_replace('_', ' ', ucfirst($lead->status)) }}
                                    </span>
                                </td>
                                <td class="text-sm text-secondary-light">
                                    {{ $lead->assignee?->name ?? 'Unassigned' }}
                                </td>
                                <td class="text-xs text-secondary-light text-nowrap" data-order="{{ optional($lead->created_at)->timestamp ?? 0 }}">
                                    {{ optional($lead->created_at)->format('d M Y, h:i A') ?? '—' }}
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                        <button type="button"
                                            class="btn btn-sm btn-outline-primary-600 radius-8 d-inline-flex align-items-center gap-1 px-2"
                                            data-bs-toggle="modal" data-bs-target="#contactLeadModal"
                                            data-action="{{ route('admin.ecommerce.contact-leads.update', $lead) }}"
                                            data-name="{{ $lead->name }}"
                                            data-email="{{ $lead->email }}"
                                            data-phone="{{ $lead->phone ?? '' }}"
                                            data-subject="{{ $lead->subject ?? 'No Subject' }}"
                                            data-message="{{ $lead->message ?? '' }}"
                                            data-status="{{ $lead->status }}"
                                            data-assigned="{{ $lead->assigned_to ?? '' }}"
                                            data-date="{{ optional($lead->created_at)->format('d M Y, h:i A') ?? '—' }}">
                                            <iconify-icon icon="solar:eye-linear"></iconify-icon> View
                                        </button>
                                        <form method="POST" action="{{ route('admin.ecommerce.contact-leads.destroy', $lead) }}" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                class="btn btn-sm btn-outline-danger-600 radius-8 d-inline-flex align-items-center px-2"
                                                title="Delete lead"
                                                aria-label="Delete lead"
                                                onclick="return confirm('Delete this lead?')">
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

        @if ($leads->hasPages())
            <div class="card-footer bg-base border-top py-3 px-4">
                @include('admin.partials.pagination', ['items' => $leads])
            </div>
        @endif
    </div>

    {{-- Contact Lead View & Update Modal --}}
    <div class="modal fade" id="contactLeadModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <form method="POST" id="contactLeadForm" class="modal-content">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <div>
                        <h6 class="modal-title mb-0" data-fill="name">Lead Details</h6>
                        <span class="text-xs text-secondary-light" data-fill="meta"></span>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <div class="text-xs fw-semibold text-secondary-light text-uppercase mb-1">Subject</div>
                        <div class="text-sm fw-semibold text-dark" data-fill="subject"></div>
                    </div>
                    <div class="mb-4">
                        <div class="text-xs fw-semibold text-secondary-light text-uppercase mb-2">Message</div>
                        <div class="p-3 radius-10 bg-neutral-50 border text-sm text-dark" style="white-space: pre-line; line-height: 1.65;" data-fill="message"></div>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label text-sm fw-semibold">Status</label>
                            <select name="status" class="form-select">
                                <option value="new">New</option>
                                <option value="in_progress">In Progress</option>
                                <option value="closed">Closed</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label text-sm fw-semibold">Assign To</label>
                            <select name="assigned_to" class="form-select">
                                <option value="">Unassigned</option>
                                @foreach ($users as $user)
                                    <option value="{{ $user->id }}">{{ $user->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary radius-8" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-sm btn-primary-600 radius-8">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <style>
        #contactLeadsTable_wrapper .dt-layout-row:first-child,
        #contactLeadsTable_wrapper .dt-layout-row:last-child {
            display: none;
        }
        #contactLeadsTable thead th {
            white-space: nowrap;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        #contactLeadsTable tbody td {
            padding-top: 10px;
            padding-bottom: 10px;
        }
    </style>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                if (window.jQuery && jQuery.fn.DataTable && document.getElementById('contactLeadsTable')) {
                    jQuery('#contactLeadsTable').DataTable({
                        paging: false,
                        searching: false,
                        info: false,
                        autoWidth: false,
                        order: [[4, 'desc']],
                        columnDefs: [{ orderable: false, targets: [5] }],
                        language: { emptyTable: 'No contact leads found matching your filters.' }
                    });
                }

                const modal = document.getElementById('contactLeadModal');
                if (modal) {
                    modal.addEventListener('show.bs.modal', function(event) {
                        const btn = event.relatedTarget;
                        if (!btn) return;
                        const d = btn.dataset;
                        const form = document.getElementById('contactLeadForm');
                        form.setAttribute('action', d.action || '#');
                        modal.querySelector('[data-fill="name"]').textContent = d.name || 'Lead';
                        modal.querySelector('[data-fill="meta"]').textContent = [d.email, d.phone, d.date].filter(Boolean).join(' · ');
                        modal.querySelector('[data-fill="subject"]').textContent = d.subject || 'No Subject';
                        modal.querySelector('[data-fill="message"]').textContent = d.message || 'No message provided.';
                        form.querySelector('[name="status"]').value = d.status || 'new';
                        form.querySelector('[name="assigned_to"]').value = d.assigned || '';
                    });
                }
            });
        </script>
    @endpush
@endsection
