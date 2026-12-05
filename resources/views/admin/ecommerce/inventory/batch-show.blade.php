@extends('layouts.admin')
@php
    $title = 'Batch Traceability · '.$batch->batch_no;
    $subTitle = 'Ecommerce / Inventory / Batch #'.$batch->batch_no;
    $statusKey = $batch->expiryStatus();
@endphp

@section('content')
    @include('admin.partials.messages')

    <div class="mb-16 d-flex flex-wrap gap-2">
        <a href="{{ route('admin.ecommerce.inventory.index') }}" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1">
            <iconify-icon icon="lucide:arrow-left"></iconify-icon> Back to Inventory &amp; Batches
        </a>
        @if ($batch->manufacturingBatch)
            <a href="{{ route('admin.ecommerce.inventory.masters.show', $batch->manufacturingBatch) }}" class="btn btn-sm btn-outline-primary">
                View Full Production Batch ({{ $batch->batch_no }})
            </a>
        @endif
    </div>

    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24 d-flex justify-content-between align-items-center">
            <div>
                <h5 class="card-title mb-0">Batch Provenance: <code>{{ $batch->batch_no }}</code></h5>
                <small class="text-secondary-light">{{ $batch->product?->name }} — {{ $batch->productVariant?->name ?? 'Default Unit' }}</small>
            </div>
            @if (! $batch->is_active)
                <span class="badge bg-neutral-200 text-dark">Quarantined</span>
            @elseif ($statusKey === 'expired')
                <span class="badge bg-danger-focus text-danger-main">Expired</span>
            @elseif ($statusKey === 'expiring_soon')
                <span class="badge bg-warning-focus text-warning-main">Expiring Soon</span>
            @else
                <span class="badge bg-success-focus text-success-main">Valid</span>
            @endif
        </div>
        <div class="card-body p-24">
            <div class="row g-3">
                <div class="col-md-3">
                    <span class="text-secondary-light text-sm d-block">Manufacturer Name</span>
                    <strong>{{ $batch->manufacturer_name }}</strong>
                </div>
                <div class="col-md-3">
                    <span class="text-secondary-light text-sm d-block">Manufacturing Date</span>
                    <strong>{{ $batch->mfg_date?->format('d M Y') }}</strong>
                </div>
                <div class="col-md-3">
                    <span class="text-secondary-light text-sm d-block">Expiry Date</span>
                    <strong class="{{ $statusKey === 'expired' ? 'text-danger-main' : '' }}">{{ $batch->expiry_date?->format('d M Y') }}</strong>
                </div>
                <div class="col-md-3">
                    <span class="text-secondary-light text-sm d-block">Units (Avail / Alloc / Recv)</span>
                    <strong>{{ $batch->qty_available }} / {{ $batch->qty_allocated }} / {{ $batch->qty_received }}</strong>
                </div>
                @if ($batch->notes)
                    <div class="col-12">
                        <span class="text-secondary-light text-sm d-block">Notes</span>
                        <p class="mb-0">{{ $batch->notes }}</p>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="card border-0 radius-12">
        <div class="card-header bg-base border-bottom py-16 px-24">
            <h5 class="card-title mb-0">Orders &amp; Customers Using This Batch</h5>
        </div>
        <div class="card-body p-24">
            <div class="table-responsive">
                <table class="table bordered-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th>Order Item / Combo</th>
                            <th>Qty</th>
                            <th>Status</th>
                            <th>AWB</th>
                            <th>Allocated</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($allocations as $alloc)
                            <tr>
                                <td>
                                    @if ($alloc->order)
                                        <a href="{{ route('admin.ecommerce.orders.show', $alloc->order) }}" class="fw-bold text-primary-600">
                                            #{{ $alloc->order->order_number }}
                                        </a>
                                    @else
                                        <span class="text-muted">Deleted Order</span>
                                    @endif
                                </td>
                                <td>
                                    <div>{{ $alloc->order?->customer_name ?? 'N/A' }}</div>
                                    <small class="text-secondary-light">{{ $alloc->order?->customer_phone ?? '' }}</small>
                                </td>
                                <td>{{ $alloc->orderItem?->product_name ?? 'Item' }}</td>
                                <td class="fw-bold">{{ $alloc->quantity }}</td>
                                <td>
                                    @if ($alloc->released_at)
                                        <span class="badge bg-neutral-200 text-dark">Released ({{ $alloc->released_at->format('d M') }})</span>
                                    @else
                                        <span class="badge bg-info-focus text-info-main">{{ ucfirst($alloc->order?->status ?? 'active') }}</span>
                                    @endif
                                </td>
                                <td><code>{{ $alloc->order?->awb_code ?: '—' }}</code></td>
                                <td>
                                    <div class="text-sm">{{ $alloc->allocated_at?->format('d M Y H:i') }}</div>
                                    <small class="text-secondary-light">{{ $alloc->allocatedBy?->name ?? 'System' }}</small>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-4 text-secondary-light">No orders have been allocated from this batch yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-20">
                {{ $allocations->links() }}
            </div>
        </div>
    </div>
@endsection
