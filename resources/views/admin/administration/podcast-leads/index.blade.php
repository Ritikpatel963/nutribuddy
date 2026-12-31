@extends('layouts.admin')

@php
    $title = 'Podcast Leads';
    $subTitle = 'CRM / Podcast Leads';
    $adminUser = auth('admin')->user();
    $canManage = ($adminUser?->hasRole('Super Admin', 'admin') ?? false)
        || ($adminUser?->checkPermissionTo('manage administration', 'admin') ?? false);
    $hasFilters = request()->anyFilled(['search', 'type', 'status']);
@endphp

@section('content')
    {{-- Compact KPI strip --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">Total Leads</div>
                        <h5 class="mb-0 fw-bold text-dark">{{ number_format($counts['total']) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-primary-100 text-primary-600 d-inline-flex align-items-center justify-content-center flex-shrink-0">
                        <iconify-icon icon="solar:microphone-3-bold" class="text-xl"></iconify-icon>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">Expert Questions</div>
                        <h5 class="mb-0 fw-bold text-primary-600">{{ number_format($counts['questions']) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-info-100 text-info-600 d-inline-flex align-items-center justify-content-center flex-shrink-0">
                        <iconify-icon icon="solar:question-circle-bold" class="text-xl"></iconify-icon>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">Guest Applications</div>
                        <h5 class="mb-0 fw-bold text-purple">{{ number_format($counts['guests']) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-lilac-100 text-lilac-600 d-inline-flex align-items-center justify-content-center flex-shrink-0">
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
                        <h5 class="mb-0 fw-bold text-warning-600">{{ number_format($counts['new']) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-warning-100 text-warning-600 d-inline-flex align-items-center justify-content-center flex-shrink-0">
                        <iconify-icon icon="solar:inbox-unread-bold" class="text-xl"></iconify-icon>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="card border">
        <div class="card-header bg-base border-bottom py-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h5 class="card-title mb-0">Podcast Leads Inbox</h5>
                    <span class="text-xs text-secondary-light">Click <strong>View</strong> to read the full question or guest topic and update status.</span>
                </div>
                <div class="d-flex flex-wrap gap-1">
                    <a href="{{ route('admin.ecommerce.podcast-leads.index') }}"
                        class="btn btn-sm {{ $selectedType === '' ? 'btn-primary-600' : 'btn-outline-primary-600' }} radius-8">
                        All ({{ $counts['total'] }})
                    </a>
                    <a href="{{ route('admin.ecommerce.podcast-leads.index', ['type' => 'question']) }}"
                        class="btn btn-sm {{ $selectedType === 'question' ? 'btn-primary-600' : 'btn-outline-primary-600' }} radius-8">
                        Questions ({{ $counts['questions'] }})
                    </a>
                    <a href="{{ route('admin.ecommerce.podcast-leads.index', ['type' => 'guest']) }}"
                        class="btn btn-sm {{ $selectedType === 'guest' ? 'btn-primary-600' : 'btn-outline-primary-600' }} radius-8">
                        Guests ({{ $counts['guests'] }})
                    </a>
                </div>
            </div>

            <form method="GET" action="{{ route('admin.ecommerce.podcast-leads.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-5 col-xl-4">
                    <label class="form-label text-xs text-secondary-light mb-1">Search</label>
                    <input type="search" name="search" value="{{ request('search') }}" class="form-control form-control-sm"
                        placeholder="Name, email, phone, topic, expertise...">
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label text-xs text-secondary-light mb-1">Type</label>
                    <select name="type" class="form-select form-select-sm">
                        <option value="">All Types</option>
                        @foreach ($types as $key => $label)
                            <option value="{{ $key }}" @selected($selectedType === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2 col-xl-2">
                    <label class="form-label text-xs text-secondary-light mb-1">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Statuses</option>
                        @foreach ($statuses as $key => $label)
                            <option value="{{ $key }}" @selected($selectedStatus === $key)>{{ $label }}</option>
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
                        <a href="{{ route('admin.ecommerce.podcast-leads.index') }}" class="btn btn-sm btn-outline-secondary radius-8">Reset</a>
                    @endif
                </div>
            </form>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table bordered-table table-hover align-middle mb-0 w-100" id="podcastLeadsTable">
                    <thead>
                        <tr>
                            <th style="width: 145px;">Type</th>
                            <th style="min-width: 185px;">Name &amp; Profile</th>
                            <th style="min-width: 185px;">Contact Info</th>
                            <th style="width: 120px;">Status</th>
                            <th style="width: 145px;">Submitted</th>
                            <th class="text-end" style="width: 165px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($leads as $lead)
                            @php
                                $statusBadge = match ($lead->status) {
                                    'new' => 'bg-info-100 text-info-600',
                                    'reviewed' => 'bg-warning-100 text-warning-600',
                                    'scheduled' => 'bg-primary-100 text-primary-600',
                                    'closed' => 'bg-success-100 text-success-600',
                                    default => 'bg-secondary-100 text-secondary-600',
                                };
                                $typeBadge = $lead->isGuest()
                                    ? 'bg-primary-100 text-primary-600'
                                    : 'bg-warning-100 text-warning-600';
                                $profileMeta = $lead->isGuest()
                                    ? ($lead->expertise ?: '')
                                    : ($lead->child_age ? 'Child Age: ' . $lead->child_age : '');
                            @endphp
                            <tr>
                                <td class="text-nowrap">
                                    <span class="badge {{ $typeBadge }} px-2 py-1 text-xs">{{ $lead->typeLabel() }}</span>
                                </td>
                                <td>
                                    <div class="text-sm fw-semibold text-dark text-truncate" style="max-width: 200px;">
                                        {{ $lead->name ?: 'Anonymous Parent' }}
                                    </div>
                                    @if ($profileMeta !== '')
                                        <div class="text-xs text-secondary-light text-truncate" style="max-width: 200px;">{{ $profileMeta }}</div>
                                    @endif
                                </td>
                                <td>
                                    @if ($lead->email || $lead->phone)
                                        @if ($lead->email)
                                            <div class="text-sm text-dark text-truncate" style="max-width: 200px;">{{ $lead->email }}</div>
                                        @endif
                                        @if ($lead->phone)
                                            <div class="text-xs text-secondary-light">{{ $lead->phone }}</div>
                                        @endif
                                    @else
                                        <span class="text-xs text-secondary-light">—</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $statusBadge }} px-2 py-1 text-xs text-nowrap">{{ $lead->statusLabel() }}</span>
                                </td>
                                <td class="text-xs text-secondary-light text-nowrap" data-order="{{ optional($lead->created_at)->timestamp ?? 0 }}">
                                    {{ $lead->created_at?->format('d M Y, h:i A') ?? '—' }}
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                        <button type="button"
                                            class="btn btn-sm btn-outline-primary-600 radius-8 d-inline-flex align-items-center gap-1 px-2"
                                            data-bs-toggle="modal" data-bs-target="#podcastLeadModal"
                                            data-action="{{ route('admin.ecommerce.podcast-leads.update', $lead) }}"
                                            data-type="{{ $lead->typeLabel() }}"
                                            data-name="{{ $lead->name ?: 'Anonymous Parent' }}"
                                            data-profile="{{ $profileMeta }}"
                                            data-email="{{ $lead->email ?? '' }}"
                                            data-phone="{{ $lead->phone ?? '' }}"
                                            data-message="{{ $lead->message ?? '' }}"
                                            data-status="{{ $lead->status }}"
                                            data-note="{{ $lead->admin_note ?? '' }}"
                                            data-date="{{ $lead->created_at?->format('d M Y, h:i A') ?? '—' }}"
                                            data-can-manage="{{ $canManage ? '1' : '0' }}">
                                            <iconify-icon icon="solar:eye-linear"></iconify-icon> View
                                        </button>
                                        @if ($canManage)
                                            <form method="POST" action="{{ route('admin.ecommerce.podcast-leads.destroy', $lead) }}"
                                                class="d-inline" onsubmit="return confirm('Delete this podcast lead?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="btn btn-sm btn-outline-danger-600 radius-8 d-inline-flex align-items-center gap-1 px-2"
                                                    title="Delete podcast lead"
                                                    aria-label="Delete podcast lead">
                                                    <iconify-icon icon="mingcute:delete-2-line"></iconify-icon><span>Delete</span>
                                                </button>
                                            </form>
                                        @endif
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

    {{-- Podcast Lead View & Update Modal --}}
    <div class="modal fade" id="podcastLeadModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <form method="POST" id="podcastLeadForm" class="modal-content">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <div>
                        <div class="d-flex align-items-center gap-2 mb-1">
                            <h6 class="modal-title mb-0" data-fill="name">Podcast Lead</h6>
                            <span class="badge bg-primary-100 text-primary-600 text-xs px-2 py-1" data-fill="type"></span>
                        </div>
                        <span class="text-xs text-secondary-light" data-fill="meta"></span>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="plProfileWrap" class="mb-3 d-none">
                        <div class="text-xs fw-semibold text-secondary-light text-uppercase mb-1">Profile / Context</div>
                        <div class="text-sm text-dark" data-fill="profile"></div>
                    </div>
                    <div class="mb-4">
                        <div class="text-xs fw-semibold text-secondary-light text-uppercase mb-2">Question / Discussion Topic</div>
                        <div class="p-3 radius-10 bg-neutral-50 border text-sm text-dark" style="white-space: pre-line; line-height: 1.65;" data-fill="message"></div>
                    </div>
                    <div id="plNoteWrap" class="d-none">
                        <div class="text-xs fw-semibold text-secondary-light text-uppercase mb-1">Internal Note</div>
                        <div class="p-3 radius-10 bg-primary-50 border text-sm text-dark" style="white-space: pre-line;" data-fill="note"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary radius-8" data-bs-dismiss="modal">Close</button>
                </div>
            </form>
        </div>
    </div>

    <style>
        #podcastLeadsTable_wrapper .dt-layout-row:first-child,
        #podcastLeadsTable_wrapper .dt-layout-row:last-child {
            display: none;
        }
        #podcastLeadsTable thead th {
            white-space: nowrap;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        #podcastLeadsTable tbody td {
            padding-top: 10px;
            padding-bottom: 10px;
        }
    </style>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                if (window.jQuery && jQuery.fn.DataTable && document.getElementById('podcastLeadsTable')) {
                    jQuery('#podcastLeadsTable').DataTable({
                        paging: false,
                        searching: false,
                        info: false,
                        autoWidth: false,
                        order: [[4, 'desc']],
                        columnDefs: [{ orderable: false, targets: [5] }],
                        language: { emptyTable: 'No podcast questions or guest applications submitted yet.' }
                    });
                }

                const modal = document.getElementById('podcastLeadModal');
                if (modal) {
                    modal.addEventListener('show.bs.modal', function(event) {
                        const btn = event.relatedTarget;
                        if (!btn) return;
                        const d = btn.dataset;
                        const form = document.getElementById('podcastLeadForm');
                        form.setAttribute('action', d.action || '#');
                        modal.querySelector('[data-fill="name"]').textContent = d.name || 'Anonymous Parent';
                        modal.querySelector('[data-fill="type"]').textContent = d.type || '';
                        modal.querySelector('[data-fill="meta"]').textContent = [d.email, d.phone, d.date].filter(Boolean).join(' · ');

                        const profileWrap = document.getElementById('plProfileWrap');
                        if (d.profile) {
                            modal.querySelector('[data-fill="profile"]').textContent = d.profile;
                            profileWrap.classList.remove('d-none');
                        } else {
                            profileWrap.classList.add('d-none');
                        }

                        modal.querySelector('[data-fill="message"]').textContent = d.message || 'No message provided.';
                        const noteWrap = document.getElementById('plNoteWrap');
                        if (noteWrap) {
                            if (d.note) {
                                modal.querySelector('[data-fill="note"]').textContent = d.note;
                                noteWrap.classList.remove('d-none');
                            } else {
                                noteWrap.classList.add('d-none');
                            }
                        }
                    });
                }
            });
        </script>
    @endpush
@endsection
