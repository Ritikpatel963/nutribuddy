@extends('layouts.admin')
@php
    $title = 'Refund API Logs';
    $subTitle = 'Ecommerce / Refund API Logs';
@endphp

@section('content')
    <div class="row g-3 mb-20">
        <div class="col-md-3 col-sm-6">
            <div class="card border-0 radius-12 h-100">
                <div class="card-body p-16">
                    <div class="text-xs text-secondary-light fw-bold text-uppercase mb-1">Total API &amp; Webhook Logs</div>
                    <h4 class="mb-0 fw-bold">{{ number_format($summary['total']) }}</h4>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card border-0 radius-12 h-100 {{ $summary['unresolved_errors'] > 0 ? 'border border-danger-200 bg-danger-50' : '' }}">
                <div class="card-body p-16">
                    <div class="text-xs text-danger-600 fw-bold text-uppercase mb-1">Unresolved Errors</div>
                    <h4 class="mb-0 fw-bold text-danger-600">{{ number_format($summary['unresolved_errors']) }}</h4>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card border-0 radius-12 h-100">
                <div class="card-body p-16">
                    <div class="text-xs text-warning-600 fw-bold text-uppercase mb-1">Queued / Pending</div>
                    <h4 class="mb-0 fw-bold text-warning-600">{{ number_format($summary['pending']) }}</h4>
                </div>
            </div>
        </div>
        <div class="col-md-3 col-sm-6">
            <div class="card border-0 radius-12 h-100">
                <div class="card-body p-16">
                    <div class="text-xs text-success-600 fw-bold text-uppercase mb-1">Settled / Succeeded</div>
                    <h4 class="mb-0 fw-bold text-success-600">{{ number_format($summary['success']) }}</h4>
                </div>
            </div>
        </div>
    </div>

    {{-- Filters --}}
    <div class="card border-0 radius-12 mb-20">
        <div class="card-body p-20">
            <form method="GET" action="{{ route('admin.ecommerce.refund-logs.index') }}" class="row g-3 align-items-end">
                <div class="col-lg-3 col-md-6">
                    <label class="form-label text-xs fw-bold text-uppercase text-secondary-light mb-1">Search</label>
                    <input type="text" name="search" value="{{ $search }}" class="form-control"
                        placeholder="Order #, Return #, Refund ID, Error...">
                </div>
                <div class="col-lg-2 col-md-4">
                    <label class="form-label text-xs fw-bold text-uppercase text-secondary-light mb-1">Gateway</label>
                    <select name="provider" class="form-select">
                        <option value="">All Gateways</option>
                        <option value="cashfree" {{ $provider === 'cashfree' ? 'selected' : '' }}>Cashfree</option>
                        <option value="razorpay" {{ $provider === 'razorpay' ? 'selected' : '' }}>Razorpay</option>
                    </select>
                </div>
                <div class="col-lg-2 col-md-4">
                    <label class="form-label text-xs fw-bold text-uppercase text-secondary-light mb-1">Status</label>
                    <select name="status" class="form-select">
                        <option value="">All Statuses</option>
                        @foreach (['queued', 'pending', 'success', 'failed', 'error'] as $st)
                            <option value="{{ $st }}" {{ $status === $st ? 'selected' : '' }}>{{ ucfirst($st) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-2 col-md-4">
                    <label class="form-label text-xs fw-bold text-uppercase text-secondary-light mb-1">Direction</label>
                    <select name="direction" class="form-select">
                        <option value="">All Types</option>
                        <option value="outbound_api" {{ $direction === 'outbound_api' ? 'selected' : '' }}>Outbound API</option>
                        <option value="status_sync" {{ $direction === 'status_sync' ? 'selected' : '' }}>Status Sync</option>
                        <option value="webhook_inbound" {{ $direction === 'webhook_inbound' ? 'selected' : '' }}>Webhook</option>
                    </select>
                </div>
                <div class="col-lg-3 col-md-12 d-flex align-items-center gap-2 justify-content-lg-end flex-wrap">
                    <div class="form-check me-2 mb-0">
                        <input class="form-check-input" type="checkbox" name="unresolved" value="1" id="unresolvedErrorsOnly" {{ $unresolvedOnly ? 'checked' : '' }}>
                        <label class="form-check-label text-sm fw-semibold" for="unresolvedErrorsOnly">Errors Only</label>
                    </div>
                    <button type="submit" class="btn btn-primary-600 d-inline-flex align-items-center gap-1">
                        <iconify-icon icon="lucide:search" style="font-size:15px;"></iconify-icon> Filter
                    </button>
                    @if ($search !== '' || $provider !== '' || $status !== '' || $direction !== '' || $unresolvedOnly)
                        <a href="{{ route('admin.ecommerce.refund-logs.index') }}" class="btn btn-outline-secondary">Reset</a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- Logs Table --}}
    <div class="card border-0 radius-12">
        <div class="card-header bg-base border-bottom py-16 px-24 d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">Gateway Refund API &amp; Webhook Logs</h5>
            <span class="text-secondary-light text-sm">
                Showing {{ $logs->firstItem() ?? 0 }}–{{ $logs->lastItem() ?? 0 }} of {{ number_format($logs->total()) }}
            </span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table bordered-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th class="ps-24">Time &amp; Actor</th>
                            <th>Order / Return</th>
                            <th>Gateway &amp; Action</th>
                            <th>Refund IDs</th>
                            <th>Amount / HTTP</th>
                            <th>Status &amp; Error</th>
                            <th class="text-end pe-24">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($logs as $log)
                            @php
                                $badgeClass = match ($log->status) {
                                    'success' => 'success',
                                    'failed', 'error' => 'danger',
                                    'pending', 'queued' => 'warning',
                                    default => 'neutral',
                                };
                                $canRetry = $log->payment && $log->payment->status === 'failed' && auth('admin')->user()?->can('manage orders');
                                $canSync = $log->payment && in_array($log->payment->status, ['processing', 'initiated'], true) && auth('admin')->user()?->can('manage orders');
                                $canResolve = in_array($log->status, ['failed', 'error'], true) && ! $log->resolved_at && auth('admin')->user()?->can('manage orders');
                            @endphp
                            <tr>
                                <td class="ps-24">
                                    <div class="fw-medium text-sm text-dark">{{ optional($log->created_at)->format('d M Y, h:i:s A') }}</div>
                                    <small class="text-secondary-light">
                                        {{ $log->initiatedBy ? 'By: '.$log->initiatedBy->name : 'System / Webhook' }}
                                    </small>
                                </td>
                                <td>
                                    @if ($log->order)
                                        <div>
                                            <a href="{{ route('admin.ecommerce.orders.show', $log->order_id) }}" class="fw-bold text-primary-600 text-decoration-underline">
                                                #{{ $log->order->order_number }}
                                            </a>
                                        </div>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                    @if ($log->orderReturn)
                                        <small class="d-block">
                                            Return:
                                            <a href="{{ route('admin.ecommerce.order-returns.show', $log->order_return_id) }}" class="text-dark fw-semibold text-decoration-underline">
                                                #{{ $log->orderReturn->return_number }}
                                            </a>
                                        </small>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border fw-bold">{{ strtoupper($log->provider) }}</span>
                                    <small class="d-block text-secondary mt-1">{{ str_replace('_', ' ', $log->direction) }} · <code>{{ $log->action }}</code></small>
                                </td>
                                <td>
                                    @if ($log->gateway_refund_id)
                                        <div class="text-xs">GW: <code>{{ $log->gateway_refund_id }}</code></div>
                                    @endif
                                    @if ($log->merchant_refund_id)
                                        <div class="text-xs text-secondary-light">Ref: <code>{{ $log->merchant_refund_id }}</code></div>
                                    @endif
                                    @if (! $log->gateway_refund_id && ! $log->merchant_refund_id)
                                        <span class="text-muted text-xs">—</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-bold text-dark">INR {{ number_format((float) ($log->amount ?? 0), 2) }}</div>
                                    <small class="text-secondary-light">
                                        @if ($log->http_status)
                                            HTTP {{ $log->http_status }}
                                        @endif
                                        @if ($log->duration_ms !== null)
                                            · {{ $log->duration_ms }}ms
                                        @endif
                                    </small>
                                </td>
                                <td style="max-width: 280px;">
                                    <span class="badge bg-{{ $badgeClass }}-100 text-{{ $badgeClass }}-600">{{ strtoupper($log->status) }}</span>
                                    @if ($log->resolved_at)
                                        <span class="badge bg-success-50 text-success-700 border border-success-200 ms-1">Resolved</span>
                                    @endif
                                    @if ($log->error_code || $log->error_message)
                                        <div class="text-xs text-danger-600 mt-1 text-break">
                                            @if ($log->error_code)
                                                <strong>[{{ $log->error_code }}]</strong>
                                            @endif
                                            {{ \Illuminate\Support\Str::limit($log->error_message, 120) }}
                                        </div>
                                    @endif
                                </td>
                                <td class="text-end pe-24">
                                    <div class="d-inline-flex align-items-center gap-1 flex-wrap justify-content-end">
                                        <button type="button"
                                            class="btn btn-sm btn-outline-secondary inspect-log-btn"
                                            data-bs-toggle="modal"
                                            data-bs-target="#inspectRefundLogModal"
                                            data-endpoint="{{ ($log->http_method ? $log->http_method.' ' : '').($log->endpoint ?: $log->action) }}"
                                            data-error="{{ trim(($log->error_code ? '['.$log->error_code.'] ' : '').($log->error_message ?? '')) }}"
                                            data-request='@json($log->request_payload ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)'
                                            data-response='@json($log->response_payload ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)'>
                                            Inspect
                                        </button>
                                        @if ($canRetry)
                                            <form method="POST" action="{{ route('admin.ecommerce.refund-logs.retry', $log->payment) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-danger-600">Retry</button>
                                            </form>
                                        @elseif ($canSync)
                                            <form method="POST" action="{{ route('admin.ecommerce.refund-logs.sync', $log->payment) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-primary-600">Sync</button>
                                            </form>
                                        @endif
                                        @if ($canResolve)
                                            <form method="POST" action="{{ route('admin.ecommerce.refund-logs.resolve', $log) }}" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-success-600" title="Mark Error Resolved">Resolve</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-48 text-secondary-light">No refund API logs recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($logs->hasPages())
                <div class="p-20 border-top">
                    @include('admin.partials.pagination', ['items' => $logs])
                </div>
            @endif
        </div>
    </div>

    {{-- Payload Inspector Modal --}}
    <div class="modal fade" id="inspectRefundLogModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Refund API Payload Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <div class="text-xs fw-bold text-uppercase text-secondary-light">Endpoint / Event</div>
                        <code id="logModalEndpoint" class="d-block mt-1"></code>
                    </div>
                    <div id="logModalErrorBox" class="alert alert-danger d-none py-2 px-3 text-sm mb-3"></div>
                    <div class="mb-3">
                        <div class="text-xs fw-bold text-uppercase text-secondary-light mb-1">Request Payload</div>
                        <pre id="logModalRequest" class="p-3 bg-light border rounded text-xs mb-0" style="max-height:220px;overflow:auto;"></pre>
                    </div>
                    <div>
                        <div class="text-xs fw-bold text-uppercase text-secondary-light mb-1">Response / Webhook Payload</div>
                        <pre id="logModalResponse" class="p-3 bg-light border rounded text-xs mb-0" style="max-height:260px;overflow:auto;"></pre>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const modal = document.getElementById('inspectRefundLogModal');
            if (!modal) return;
            modal.addEventListener('show.bs.modal', function(event) {
                const btn = event.relatedTarget;
                modal.querySelector('#logModalEndpoint').textContent = btn.getAttribute('data-endpoint') || 'N/A';
                const errText = (btn.getAttribute('data-error') || '').trim();
                const errBox = modal.querySelector('#logModalErrorBox');
                if (errText) {
                    errBox.textContent = errText;
                    errBox.classList.remove('d-none');
                } else {
                    errBox.classList.add('d-none');
                }
                modal.querySelector('#logModalRequest').textContent = btn.getAttribute('data-request') || '{}';
                modal.querySelector('#logModalResponse').textContent = btn.getAttribute('data-response') || '{}';
            });
        });
    </script>
@endsection
