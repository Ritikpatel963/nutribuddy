@extends('layouts.admin')
@php
    $title = 'Orders';
    $subTitle = 'Ecommerce / Orders';

    $statusBadgeClass = static function (string $status): string {
        return match (strtolower($status)) {
            'delivered', 'completed' => 'success',
            'confirmed', 'processing', 'packed', 'shipped' => 'info',
            'cancelled', 'returned' => 'danger',
            default => 'warning',
        };
    };

    $paymentBadgeClass = static function (string $paymentStatus): string {
        return match (strtolower($paymentStatus)) {
            'paid' => 'success',
            'failed', 'refunded' => 'danger',
            default => 'warning',
        };
    };

    $hasActiveFilters = request()->hasAny(['status', 'payment_status', 'payment_method', 'search', 'from_date', 'to_date'])
        && collect(request()->only(['status', 'payment_status', 'payment_method', 'search', 'from_date', 'to_date']))->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();
@endphp

@section('content')
    <style>
        .orders-pill-nav {
            display: flex;
            flex-wrap: nowrap;
            overflow-x: auto;
            gap: 8px;
            padding-bottom: 4px;
            scrollbar-width: thin;
        }
        .orders-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 13px;
            border-radius: 999px;
            border: 1px solid #e2e8f0;
            background: #fff;
            color: #475569;
            font-size: 13px;
            font-weight: 600;
            white-space: nowrap;
            text-decoration: none;
            transition: all 0.15s ease;
        }
        .orders-pill:hover {
            border-color: #063c36;
            color: #063c36;
        }
        .orders-pill.active {
            background: #063c36;
            border-color: #063c36;
            color: #fff;
        }
        .orders-pill .count-chip {
            font-size: 11px;
            font-weight: 700;
            padding: 1px 7px;
            border-radius: 999px;
            background: rgba(15, 23, 42, 0.08);
        }
        .orders-pill.active .count-chip {
            background: rgba(255, 255, 255, 0.22);
            color: #fff;
        }
        .orders-table td {
            vertical-align: middle;
        }
    </style>

    {{-- Quick Status Filter Bar --}}
    <div class="orders-pill-nav mb-16">
        <a href="{{ route('admin.ecommerce.orders.index', request()->except(['status', 'page'])) }}"
            class="orders-pill {{ ($selectedStatus ?? '') === '' ? 'active' : '' }}">
            All Orders <span class="count-chip">{{ number_format($totalOrdersCount ?? 0) }}</span>
        </a>
        @foreach ($statuses as $statusOption)
            <a href="{{ route('admin.ecommerce.orders.index', array_merge(request()->except(['page']), ['status' => $statusOption])) }}"
                class="orders-pill {{ ($selectedStatus ?? '') === $statusOption ? 'active' : '' }}">
                {{ ucfirst($statusOption) }}
                <span class="count-chip">{{ number_format((int) ($statusCounts[$statusOption] ?? 0)) }}</span>
            </a>
        @endforeach
    </div>

    {{-- Search, Filters & Export --}}
    <div class="card border-0 radius-12 mb-20">
        <div class="card-body p-20">
            <form method="GET" action="{{ route('admin.ecommerce.orders.index') }}" class="row g-3 align-items-end">
                @if(($selectedStatus ?? '') !== '')
                    <input type="hidden" name="status" value="{{ $selectedStatus }}">
                @endif
                <div class="col-xl-3 col-lg-4 col-md-6">
                    <label class="form-label text-xs fw-bold text-uppercase text-secondary-light mb-1">Search Orders</label>
                    <input type="text" name="search" value="{{ $search ?? '' }}" class="form-control"
                        placeholder="Order #, customer, phone, email, AWB...">
                </div>
                <div class="col-xl-2 col-lg-3 col-md-6">
                    <label class="form-label text-xs fw-bold text-uppercase text-secondary-light mb-1">Payment Status</label>
                    <select name="payment_status" class="form-select">
                        <option value="">All Payments</option>
                        @foreach ($paymentStatuses as $pStatus)
                            <option value="{{ $pStatus }}" {{ ($selectedPaymentStatus ?? '') === $pStatus ? 'selected' : '' }}>
                                {{ ucfirst(str_replace('_', ' ', $pStatus)) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-xl-2 col-lg-2 col-md-6">
                    <label class="form-label text-xs fw-bold text-uppercase text-secondary-light mb-1">From Date</label>
                    <input type="date" name="from_date" value="{{ $fromDate ?? '' }}" class="form-control">
                </div>
                <div class="col-xl-2 col-lg-2 col-md-6">
                    <label class="form-label text-xs fw-bold text-uppercase text-secondary-light mb-1">To Date</label>
                    <input type="date" name="to_date" value="{{ $toDate ?? '' }}" class="form-control">
                </div>
                <div class="col-xl-3 col-lg-12 d-flex flex-wrap gap-2 justify-content-xl-end">
                    <button class="btn btn-primary-600 d-inline-flex align-items-center gap-1" type="submit">
                        <iconify-icon icon="lucide:search" style="font-size:15px;"></iconify-icon> Filter
                    </button>
                    @if ($hasActiveFilters)
                        <a href="{{ route('admin.ecommerce.orders.index') }}" class="btn btn-outline-secondary" title="Reset Filters">
                            Reset
                        </a>
                    @endif
                    <a href="{{ route('admin.ecommerce.orders.export', request()->query()) }}"
                        class="btn btn-success d-inline-flex align-items-center gap-1"
                        title="Download filtered orders and summary report in Excel (.xlsx)">
                        <iconify-icon icon="lucide:file-spreadsheet" style="font-size:16px;"></iconify-icon>
                        <span>Export</span>
                    </a>
                </div>
            </form>
        </div>
    </div>

    {{-- Orders Table --}}
    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24 d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="card-title mb-0">
                Order List
                @if (($selectedStatus ?? '') !== '')
                    <span class="text-secondary-light fw-normal text-sm ms-1">· {{ ucfirst($selectedStatus) }}</span>
                @endif
            </h5>
            <span class="text-secondary-light text-sm">
                Showing {{ $orders->firstItem() ?? 0 }}–{{ $orders->lastItem() ?? 0 }} of {{ number_format($orders->total()) }}
            </span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table bordered-table orders-table mb-0">
                    <thead>
                        <tr>
                            <th class="ps-24">Order</th>
                            <th>Customer</th>
                            <th>Items</th>
                            <th>Order &amp; Payment Status</th>
                            <th>Total</th>
                            <th class="text-end pe-24">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($orders as $order)
                            @php
                                $statusClass = $statusBadgeClass($order->status);
                                $paymentClass = $paymentBadgeClass($order->payment_status);
                                $totalSavings = (float) $order->discount_total
                                    + (float) $order->coin_discount
                                    + (float) data_get($order->pricing_snapshot, 'online_switch_discount', 0);
                            @endphp
                            <tr>
                                <td class="ps-24" data-order="{{ optional($order->placed_at ?? $order->created_at)->timestamp ?? 0 }}">
                                    <div class="d-flex flex-column gap-1">
                                        <a href="{{ route('admin.ecommerce.orders.show', $order) }}"
                                            class="fw-bold text-primary-600 hover-text-primary-700 text-decoration-none">
                                            #{{ $order->order_number }}
                                        </a>
                                        <small class="text-secondary-light">
                                            {{ optional($order->placed_at ?? $order->created_at)->format('d M Y, h:i A') }}
                                        </small>
                                        @if ($order->awb_code)
                                            <small class="text-info-600 fw-medium">AWB: {{ $order->awb_code }}</small>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="d-flex flex-column">
                                        @if ($order->user_id && auth('admin')->user()?->canAny(['view customers', 'manage customers']))
                                            <a href="{{ route('admin.ecommerce.customers.show', $order->user_id) }}"
                                                class="fw-semibold text-primary-600 text-decoration-none">
                                                {{ $order->customer_name }}
                                            </a>
                                        @else
                                            <span class="fw-semibold text-dark">{{ $order->customer_name }}</span>
                                        @endif
                                        @if ($order->customer_phone)
                                            <small class="text-secondary-light">{{ $order->customer_phone }}</small>
                                        @endif
                                    </div>
                                </td>
                                <td style="min-width: 220px; max-width: 320px;">
                                    @foreach ($order->items->take(2) as $item)
                                        @php
                                            $vName = $item->item_snapshot['variant_name'] ?? ($item->productVariant?->name ?? null);
                                        @endphp
                                        <div class="{{ !$loop->last ? 'mb-1 pb-1 border-bottom border-dashed' : '' }}">
                                            <div class="d-flex align-items-center justify-content-between gap-2">
                                                <span class="text-sm fw-medium text-dark text-truncate" style="max-width: 240px;" title="{{ $item->product_name }}">
                                                    {{ $item->product_name }}
                                                </span>
                                                <span class="badge bg-light text-dark border text-xs flex-shrink-0">×{{ $item->quantity }}</span>
                                            </div>
                                            @if ($vName && $vName !== $item->product_name)
                                                <small class="text-secondary-light d-block" style="font-size: 11px;">{{ $vName }}</small>
                                            @endif
                                        </div>
                                    @endforeach
                                    @if ($order->items->count() > 2)
                                        <small class="text-primary-600 fw-semibold d-inline-block mt-1">
                                            +{{ $order->items->count() - 2 }} more item{{ $order->items->count() - 2 > 1 ? 's' : '' }}
                                        </small>
                                    @endif
                                </td>
                                <td>
                                    <div class="d-flex flex-column gap-1">
                                        <span class="badge bg-{{ $statusClass }}-100 text-{{ $statusClass }}-600 w-fit">
                                            {{ ucfirst($order->status) }}
                                        </span>
                                        <span class="badge bg-{{ $paymentClass }}-100 text-{{ $paymentClass }}-600 w-fit">
                                            {{ strtoupper($order->payment_method) }} · {{ ucfirst(str_replace('_', ' ', $order->payment_status)) }}
                                        </span>
                                    </div>
                                </td>
                                <td>
                                    <div class="fw-bold text-dark">INR {{ number_format((float) $order->grand_total, 2) }}</div>
                                    @if ($totalSavings > 0)
                                        <small class="text-success-600 d-block">Saved INR {{ number_format($totalSavings, 2) }}</small>
                                    @elseif ((float) data_get($order->pricing_snapshot, 'cod_fee', 0) > 0)
                                        <small class="text-secondary-light d-block">Incl. COD Fee</small>
                                    @endif
                                </td>
                                <td class="text-end pe-24">
                                    <div class="d-inline-flex align-items-center justify-content-end gap-1 flex-wrap">
                                        <a href="{{ route('admin.ecommerce.orders.show', $order) }}"
                                            class="btn btn-sm btn-primary-600 radius-8 d-inline-flex align-items-center gap-1">
                                            <iconify-icon icon="lucide:eye"></iconify-icon> Manage
                                        </a>
                                        <button type="button"
                                            class="btn btn-sm btn-outline-success-600 radius-8 d-inline-flex align-items-center gap-1 edit-btn"
                                            data-bs-toggle="modal"
                                            data-bs-target="#editOrderStatusModal"
                                            data-order-number="#{{ $order->order_number }}"
                                            data-status="{{ $order->status }}"
                                            data-payment_status="{{ $order->payment_status }}"
                                            data-action="{{ route('admin.ecommerce.orders.update-status', $order) }}">
                                            <iconify-icon icon="lucide:edit"></iconify-icon> Status
                                        </button>
                                        <a href="{{ route('admin.ecommerce.invoices.show', $order) }}"
                                            class="btn btn-sm btn-outline-secondary radius-8 d-inline-flex align-items-center gap-1"
                                            title="View Official Invoice">
                                            <iconify-icon icon="lucide:file-text"></iconify-icon>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-48 text-secondary-light">
                                    No orders matched your current filters.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($orders->hasPages())
                <div class="p-20 border-top">
                    @include('admin.partials.pagination', ['items' => $orders])
                </div>
            @endif
        </div>
    </div>

    <!-- Edit Order Status Modal -->
    <div class="modal fade" id="editOrderStatusModal" tabindex="-1" aria-labelledby="editOrderStatusModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="editOrderStatusModalLabel">Update Order Status</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="editOrderStatusForm" method="POST">
                    @csrf
                    @method('PATCH')
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Order Status</label>
                            <select name="status" id="edit_order_status" class="form-select" required>
                                @foreach ($statuses as $statusOption)
                                    <option value="{{ $statusOption }}">{{ ucfirst($statusOption) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fw-semibold">Payment Status</label>
                            <select name="payment_status" id="edit_payment_status" class="form-select" required>
                                @foreach ($paymentStatuses as $pStatusOption)
                                    <option value="{{ $pStatusOption }}">{{ ucfirst(str_replace('_', ' ', $pStatusOption)) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary-600">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const editModal = document.getElementById('editOrderStatusModal');
            if (editModal) {
                editModal.addEventListener('show.bs.modal', function(event) {
                    const button = event.relatedTarget;
                    const form = editModal.querySelector('#editOrderStatusForm');
                    form.setAttribute('action', button.getAttribute('data-action'));

                    const orderNum = button.getAttribute('data-order-number');
                    editModal.querySelector('#editOrderStatusModalLabel').textContent = orderNum
                        ? `Update Order ${orderNum}`
                        : 'Update Order Status';

                    editModal.querySelector('#edit_order_status').value = button.getAttribute('data-status');
                    editModal.querySelector('#edit_payment_status').value = button.getAttribute('data-payment_status');
                });
            }
        });
    </script>
@endsection
