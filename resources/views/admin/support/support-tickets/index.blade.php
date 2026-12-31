@extends('layouts.admin')
@php
    $title = 'Support Tickets';
    $subTitle = 'CRM / Support Tickets';
    $hasFilters = request()->anyFilled(['search', 'status', 'priority']);
@endphp

@section('content')
    {{-- Compact KPI strip --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">Total Tickets</div>
                        <h5 class="mb-0 fw-bold text-dark">{{ number_format((int) ($summary->total ?? 0)) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-primary-100 text-primary-600 d-inline-flex align-items-center justify-content-center flex-shrink-0">
                        <iconify-icon icon="solar:ticket-bold" class="text-xl"></iconify-icon>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">Open</div>
                        <h5 class="mb-0 fw-bold text-warning-600">{{ number_format((int) ($summary->open_count ?? 0)) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-warning-100 text-warning-600 d-inline-flex align-items-center justify-content-center flex-shrink-0">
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
                        <h5 class="mb-0 fw-bold text-info-600">{{ number_format((int) ($summary->in_progress_count ?? 0)) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-info-100 text-info-600 d-inline-flex align-items-center justify-content-center flex-shrink-0">
                        <iconify-icon icon="solar:clock-circle-bold" class="text-xl"></iconify-icon>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">Resolved / Closed</div>
                        <h5 class="mb-0 fw-bold text-success-600">{{ number_format((int) ($summary->resolved_count ?? 0)) }}</h5>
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
                    <h5 class="card-title mb-0">Support Tickets</h5>
                    <span class="text-xs text-secondary-light">Track customer queries, update priority, and reply via ticket chat.</span>
                </div>
                <span class="badge bg-neutral-100 text-dark border px-3 py-2 text-xs fw-semibold">
                    Showing {{ $tickets->firstItem() ?? 0 }}–{{ $tickets->lastItem() ?? 0 }} of {{ $tickets->total() }}
                </span>
            </div>

            <form method="GET" action="{{ route('admin.ecommerce.support-tickets.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-5 col-xl-4">
                    <label class="form-label text-xs text-secondary-light mb-1">Search</label>
                    <input type="search" name="search" value="{{ request('search') }}" class="form-control form-control-sm"
                        placeholder="Ticket #, subject, customer name or email...">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label text-xs text-secondary-light mb-1">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Statuses</option>
                        <option value="open" @selected(request('status') === 'open')>Open</option>
                        <option value="in_progress" @selected(request('status') === 'in_progress')>In Progress</option>
                        <option value="resolved" @selected(request('status') === 'resolved')>Resolved</option>
                        <option value="closed" @selected(request('status') === 'closed')>Closed</option>
                    </select>
                </div>
                <div class="col-6 col-md-2 col-xl-2">
                    <label class="form-label text-xs text-secondary-light mb-1">Priority</label>
                    <select name="priority" class="form-select form-select-sm">
                        <option value="">All Priorities</option>
                        <option value="high" @selected(request('priority') === 'high')>High</option>
                        <option value="medium" @selected(request('priority') === 'medium')>Medium</option>
                        <option value="low" @selected(request('priority') === 'low')>Low</option>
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
                        <a href="{{ route('admin.ecommerce.support-tickets.index') }}" class="btn btn-sm btn-outline-secondary radius-8">Reset</a>
                    @endif
                </div>
            </form>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table bordered-table table-hover align-middle mb-0 w-100" id="supportTicketsTable">
                    <thead>
                        <tr>
                            <th style="min-width: 140px;">Ticket #</th>
                            <th style="min-width: 220px;">Subject</th>
                            <th style="min-width: 165px;">Customer</th>
                            <th style="width: 120px;">Status</th>
                            <th style="width: 105px;">Priority</th>
                            <th style="width: 150px;">Last Activity</th>
                            <th class="text-end" style="width: 185px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tickets as $ticket)
                            @php
                                $statusClass = match(strtolower((string) $ticket->status)) {
                                    'resolved', 'closed' => 'success',
                                    'in_progress' => 'info',
                                    default => 'warning'
                                };
                                $priorityClass = match(strtolower((string) $ticket->priority)) {
                                    'high' => 'danger',
                                    'medium' => 'warning',
                                    default => 'success'
                                };
                                $priorityRank = match(strtolower((string) $ticket->priority)) {
                                    'high' => 3,
                                    'medium' => 2,
                                    default => 1
                                };
                                $lastAt = $ticket->last_replied_at ?? $ticket->created_at;
                            @endphp
                            <tr>
                                <td class="text-nowrap">
                                    <a href="{{ route('admin.ecommerce.support-tickets.show', $ticket) }}" class="text-sm fw-bold text-primary-600 text-decoration-none">
                                        {{ $ticket->ticket_number }}
                                    </a>
                                </td>
                                <td>
                                    <div class="text-sm text-dark fw-medium text-truncate" style="max-width: 260px;" title="{{ $ticket->subject }}">
                                        {{ $ticket->subject }}
                                    </div>
                                </td>
                                <td>
                                    <div class="text-sm fw-medium text-dark text-truncate" style="max-width: 170px;">
                                        {{ $ticket->user?->name ?? 'Guest' }}
                                    </div>
                                    <div class="text-xs text-secondary-light text-truncate" style="max-width: 170px;">
                                        {{ $ticket->user?->email ?: ($ticket->user?->phone ?: '—') }}
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-{{ $statusClass }}-100 text-{{ $statusClass }}-600 px-2 py-1 text-xs text-nowrap">
                                        {{ str_replace('_', ' ', ucfirst($ticket->status)) }}
                                    </span>
                                </td>
                                <td data-order="{{ $priorityRank }}">
                                    <span class="badge bg-{{ $priorityClass }}-100 text-{{ $priorityClass }}-600 px-2 py-1 text-xs text-nowrap">
                                        {{ ucfirst($ticket->priority) }}
                                    </span>
                                </td>
                                <td class="text-xs text-secondary-light text-nowrap" data-order="{{ $lastAt?->timestamp ?? 0 }}">
                                    {{ $lastAt?->format('d M Y, h:i A') ?? '—' }}
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                        <a href="{{ route('admin.ecommerce.support-tickets.show', $ticket) }}"
                                            class="btn btn-sm btn-outline-info-600 radius-8 d-inline-flex align-items-center gap-1 px-2">
                                            <iconify-icon icon="mingcute:chat-3-line"></iconify-icon> Chat
                                        </a>
                                        <button type="button"
                                            class="btn btn-sm btn-outline-primary-600 radius-8 d-inline-flex align-items-center gap-1 px-2"
                                            data-bs-toggle="modal" data-bs-target="#editTicketModal"
                                            data-action="{{ route('admin.ecommerce.support-tickets.update', $ticket) }}"
                                            data-number="{{ $ticket->ticket_number }}"
                                            data-status="{{ $ticket->status }}"
                                            data-priority="{{ $ticket->priority }}"
                                            data-note="{{ $ticket->admin_note }}">
                                            <iconify-icon icon="mingcute:edit-2-line"></iconify-icon> Edit
                                        </button>
                                        <form method="POST" action="{{ route('admin.ecommerce.support-tickets.destroy', $ticket) }}" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                class="btn btn-sm btn-outline-danger-600 radius-8 d-inline-flex align-items-center px-2"
                                                title="Delete ticket"
                                                aria-label="Delete ticket"
                                                onclick="return confirm('Delete this ticket?')">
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

        @if ($tickets->hasPages())
            <div class="card-footer bg-base border-top py-3 px-4">
                @include('admin.partials.pagination', ['items' => $tickets])
            </div>
        @endif
    </div>

    {{-- Edit Ticket Modal --}}
    <div class="modal fade" id="editTicketModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title">Update Ticket <span id="editTicketNumber" class="text-primary-600"></span></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="editTicketForm" method="POST">
                    @csrf
                    @method('PUT')
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label text-sm fw-semibold">Status</label>
                            <select name="status" class="form-select" required>
                                <option value="open">Open</option>
                                <option value="in_progress">In Progress</option>
                                <option value="resolved">Resolved</option>
                                <option value="closed">Closed</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label text-sm fw-semibold">Priority</label>
                            <select name="priority" class="form-select" required>
                                <option value="low">Low</option>
                                <option value="medium">Medium</option>
                                <option value="high">High</option>
                            </select>
                        </div>
                        <div class="mb-0">
                            <label class="form-label text-sm fw-semibold">Admin Note</label>
                            <textarea name="admin_note" class="form-control" rows="3" placeholder="Internal note..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-sm btn-outline-secondary radius-8" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-sm btn-primary-600 radius-8">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <style>
        #supportTicketsTable_wrapper .dt-layout-row:first-child,
        #supportTicketsTable_wrapper .dt-layout-row:last-child {
            display: none;
        }
        #supportTicketsTable thead th {
            white-space: nowrap;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        #supportTicketsTable tbody td {
            padding-top: 10px;
            padding-bottom: 10px;
        }
    </style>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                if (window.jQuery && jQuery.fn.DataTable && document.getElementById('supportTicketsTable')) {
                    jQuery('#supportTicketsTable').DataTable({
                        paging: false,
                        searching: false,
                        info: false,
                        autoWidth: false,
                        order: [[5, 'desc']],
                        columnDefs: [{ orderable: false, targets: [6] }],
                        language: { emptyTable: 'No support tickets found matching your filters.' }
                    });
                }

                const editTicketModal = document.getElementById('editTicketModal');
                if (editTicketModal) {
                    editTicketModal.addEventListener('show.bs.modal', function(event) {
                        const button = event.relatedTarget;
                        if (!button) return;
                        const form = editTicketModal.querySelector('#editTicketForm');
                        form.setAttribute('action', button.dataset.action || '#');
                        const numEl = document.getElementById('editTicketNumber');
                        if (numEl) numEl.textContent = button.dataset.number || '';
                        form.querySelector('[name="status"]').value = button.dataset.status || 'open';
                        form.querySelector('[name="priority"]').value = button.dataset.priority || 'medium';
                        form.querySelector('[name="admin_note"]').value = button.dataset.note || '';
                    });
                }
            });
        </script>
    @endpush
@endsection
