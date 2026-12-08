@extends('layouts.admin')
@php
    $title = 'Return #' . $orderReturn->return_number;
    $subTitle = 'Ecommerce / Returns / #' . $orderReturn->return_number;
    $statusVariant = \App\Support\OrderFlow::returnStatusBadgeVariant($orderReturn->status);
    $statusLabel = \App\Support\OrderFlow::returnStatusLabel($orderReturn->status);
    $customerName = $orderReturn->order?->user?->name ?? $orderReturn->order?->customer_name ?? 'Guest Customer';
    $customerEmail = $orderReturn->order?->user?->email ?? $orderReturn->order?->customer_email ?? 'N/A';
    $customerPhone = $orderReturn->order?->customer_phone ?? null;
    $avatarInitial = strtoupper(substr(trim($customerName), 0, 1) ?: 'C');
@endphp

@section('content')
    <style>
        .return-detail-sidebar {
            position: sticky;
            top: 20px;
        }
        @media (max-width: 1199.98px) {
            .return-detail-sidebar {
                position: static;
            }
        }
    </style>

    {{-- Top Return Summary Header --}}
    <div class="card border-0 radius-12 mb-20">
        <div class="card-body p-20 d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                    <h5 class="mb-0 fw-bold">#{{ $orderReturn->return_number }}</h5>
                    <span class="badge bg-{{ $statusVariant }}-100 text-{{ $statusVariant }}-600">
                        {{ strtoupper($statusLabel) }}
                    </span>
                    @if ($orderReturn->restocked_at)
                        <span class="badge bg-success-100 text-success-600">
                            Restocked {{ $orderReturn->restocked_at->format('d M Y') }}
                        </span>
                    @endif
                </div>
                <div class="text-secondary-light text-sm d-flex flex-wrap gap-3">
                    <span>Requested: {{ optional($orderReturn->created_at)->format('d M Y, h:i A') ?? 'N/A' }}</span>
                    <span>Refund: <strong class="text-primary-600">INR {{ number_format((float) $orderReturn->refund_amount, 2) }}</strong></span>
                    <span>Qty Returning: <strong>{{ $orderReturn->items->sum('quantity') }}</strong></span>
                    @if ($orderReturn->order_id)
                        <span>
                            Order:
                            <a href="{{ route('admin.ecommerce.orders.show', $orderReturn->order_id) }}" class="fw-bold text-primary-600 text-decoration-underline">
                                #{{ $orderReturn->order?->order_number ?? 'N/A' }}
                            </a>
                        </span>
                    @endif
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('admin.ecommerce.order-returns.index') }}" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1">
                    <iconify-icon icon="lucide:arrow-left"></iconify-icon> All Returns
                </a>
                @if ($orderReturn->order_id)
                    <a href="{{ route('admin.ecommerce.orders.show', $orderReturn->order_id) }}" class="btn btn-sm btn-outline-primary-600 d-inline-flex align-items-center gap-1">
                        <iconify-icon icon="lucide:package"></iconify-icon> View Order
                    </a>
                @endif
            </div>
        </div>
    </div>

    <div class="row g-4 align-items-start">
        {{-- Left Column: Returned Items + Batch Provenance, Reason, Order Comparison --}}
        <div class="col-xl-8 d-flex flex-column gap-4">

            {{-- Returned Items & Warehouse Batch Provenance (Card-based, Zero Overflow) --}}
            <div class="card border-0 radius-12">
                <div class="card-header bg-base border-bottom py-16 px-24 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div>
                        <h5 class="card-title mb-0">Returned Items &amp; Batch Provenance</h5>
                        <small class="text-secondary-light">Check batch numbers, expiry dates &amp; manufacturer before restocking returned seal-intact units.</small>
                    </div>
                    <span class="badge bg-light text-dark border">{{ $orderReturn->items->count() }} Item(s)</span>
                </div>
                <div class="card-body p-20">
                    @forelse ($orderReturn->items as $returnItem)
                        @php
                            $productImgPath = $returnItem->orderItem?->product?->images?->first()?->image_path;
                            $productImage = $productImgPath ? asset('storage/' . $productImgPath) : asset('assets/images/logo-icon.png');
                            $variantLabel = $returnItem->orderItem?->item_snapshot['variant_name'] ?? ($returnItem->orderItem?->productVariant?->name ?? null);
                            $allocations = $returnItem->orderItem?->batchAllocations ?? collect();
                            $activeAllocations = $allocations->whereNull('released_at');
                            $displayAllocations = $activeAllocations->isNotEmpty() ? $activeAllocations : $allocations;
                        @endphp

                        <div class="border radius-12 p-16 {{ ! $loop->last ? 'mb-3' : '' }}">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                                <div class="d-flex align-items-center gap-3 min-w-0">
                                    <img src="{{ $productImage }}" class="w-48-px h-48-px radius-8 border object-fit-cover flex-shrink-0" alt="{{ $returnItem->product_name }}">
                                    <div class="min-w-0">
                                        <div class="fw-bold text-dark">{{ $returnItem->product_name }}</div>
                                        <div class="d-flex flex-wrap align-items-center gap-2 text-xs text-secondary-light mt-1">
                                            @if ($variantLabel && $variantLabel !== $returnItem->product_name)
                                                <span>{{ $variantLabel }}</span>
                                            @endif
                                            @if ($returnItem->sku)
                                                <span>SKU: <code>{{ $returnItem->sku }}</code></span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap align-items-center gap-2 flex-shrink-0">
                                    <span class="badge bg-light text-dark border">Qty: {{ $returnItem->quantity }}</span>
                                    <span class="badge bg-light text-dark border">Unit: INR {{ number_format((float) $returnItem->unit_price, 2) }}</span>
                                    <span class="badge bg-primary-50 text-primary-600 border border-primary-100 fw-bold">
                                        Refund: INR {{ number_format((float) $returnItem->line_total, 2) }}
                                    </span>
                                </div>
                            </div>

                            {{-- Batch Provenance Block --}}
                            <div class="pt-3 border-top">
                                <div class="text-xs fw-bold text-uppercase text-secondary-light mb-2">Dispatched Warehouse Batch Details</div>
                                @if ($displayAllocations->isEmpty())
                                    <div class="text-sm text-secondary-light">No warehouse batch allocation was recorded for this order item.</div>
                                @else
                                    <div class="d-flex flex-column gap-2">
                                        @foreach ($displayAllocations as $alloc)
                                            @php
                                                $batch = $alloc->batch;
                                                $isReleased = $alloc->released_at !== null;
                                                $isExpired = $batch ? $batch->isExpired() : ($alloc->expiry_date && $alloc->expiry_date->copy()->startOfDay()->lte(now()->startOfDay()));
                                                $isQuarantined = $batch ? ! $batch->isEffectivelyActive() : false;
                                            @endphp
                                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-12 rounded-8 border bg-light">
                                                <div class="min-w-0">
                                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                                        <a href="{{ route('admin.ecommerce.inventory.batches.show', $alloc->inventory_batch_id) }}"
                                                            class="fw-bold text-primary-600 text-decoration-underline">
                                                            {{ $alloc->batch_no }}
                                                        </a>
                                                        @if ($alloc->componentProduct || $alloc->componentVariant)
                                                            <span class="badge bg-primary-50 text-primary-600 text-xs">
                                                                {{ trim(($alloc->componentProduct?->name ?? '') . ($alloc->componentVariant ? ' — ' . $alloc->componentVariant->name : '')) }}
                                                            </span>
                                                        @endif
                                                        <span class="badge bg-light text-dark border text-xs">Dispatched: {{ $alloc->quantity }} pcs</span>
                                                    </div>
                                                    <small class="text-secondary-light d-block mt-1">
                                                        Mfg: <strong class="text-dark">{{ $alloc->mfg_date?->format('d M Y') ?? 'N/A' }}</strong>
                                                        · Exp: <strong class="{{ $isExpired ? 'text-danger-600' : 'text-dark' }}">{{ $alloc->expiry_date?->format('d M Y') ?? 'N/A' }}</strong>
                                                        · Manufacturer: <strong class="text-dark">{{ $alloc->manufacturer_name ?: 'N/A' }}</strong>
                                                    </small>
                                                </div>

                                                <div class="flex-shrink-0">
                                                    @if ($isReleased && $orderReturn->restocked_at)
                                                        <span class="badge bg-success-100 text-success-600">Restocked</span>
                                                    @elseif ($isReleased)
                                                        <span class="badge bg-light text-secondary border">Released</span>
                                                    @elseif ($isExpired)
                                                        <span class="badge bg-danger-100 text-danger-600">Expired (Not Restockable)</span>
                                                    @elseif ($isQuarantined)
                                                        <span class="badge bg-warning-100 text-warning-600">Quarantined Batch</span>
                                                    @else
                                                        <span class="badge bg-success-100 text-success-600">Valid · Eligible for Restock</span>
                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="text-secondary-light mb-0">No individual return line items recorded.</p>
                    @endforelse
                </div>
            </div>

            {{-- Return Reason & Evidence --}}
            <div class="card border-0 radius-12">
                <div class="card-header bg-base border-bottom py-16 px-24">
                    <h5 class="card-title mb-0">Reason &amp; Customer Evidence</h5>
                </div>
                <div class="card-body p-24 d-flex flex-column gap-3">
                    <div>
                        <div class="text-xs fw-bold text-uppercase text-secondary-light mb-1">Return Reason</div>
                        <div class="p-16 radius-8 bg-light border text-dark fw-medium">{{ $orderReturn->reason }}</div>
                    </div>

                    @if (!empty($orderReturn->media_paths) && count($orderReturn->media_paths) > 0)
                        <div>
                            <div class="text-xs fw-bold text-uppercase text-secondary-light mb-2">Uploaded Media ({{ count($orderReturn->media_paths) }})</div>
                            <div class="d-flex flex-wrap gap-3 p-16 radius-8 bg-light border">
                                @foreach ($orderReturn->media_paths as $media)
                                    @php
                                        $ext = strtolower(pathinfo($media, PATHINFO_EXTENSION));
                                    @endphp
                                    @if (in_array($ext, ['mp4', 'mov', 'avi'], true))
                                        <video width="200" height="150" controls class="radius-8 border" style="object-fit: cover;">
                                            <source src="{{ asset('storage/' . $media) }}" type="video/{{ $ext === 'mov' ? 'quicktime' : $ext }}">
                                        </video>
                                    @else
                                        <a href="{{ asset('storage/' . $media) }}" target="_blank">
                                            <img src="{{ asset('storage/' . $media) }}" alt="Return Media" class="radius-8 border" style="width: 160px; height: 120px; object-fit: cover;">
                                        </a>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @if ($orderReturn->admin_note)
                        <div>
                            <div class="text-xs fw-bold text-uppercase text-secondary-light mb-1">Admin Internal Note</div>
                            <div class="p-16 radius-8 bg-light border text-secondary" style="white-space: pre-line;">{{ $orderReturn->admin_note }}</div>
                        </div>
                    @endif
                </div>
            </div>

            {{-- Original Order Items Overview --}}
            @if ($orderReturn->order && $orderReturn->order->items->isNotEmpty())
                <div class="card border-0 radius-12">
                    <div class="card-header bg-base border-bottom py-16 px-24">
                        <h5 class="card-title mb-0">Items in Original Order #{{ $orderReturn->order->order_number }}</h5>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table bordered-table mb-0 align-middle">
                                <thead>
                                    <tr>
                                        <th class="ps-24">Product</th>
                                        <th>Batch(es)</th>
                                        <th>Price</th>
                                        <th>Ordered</th>
                                        <th>Returned Qty</th>
                                        <th class="text-end pe-24">Total</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($orderReturn->order->items as $item)
                                        @php
                                            $itemFirstImage = $item->product?->images?->first();
                                            $vName = $item->item_snapshot['variant_name'] ?? ($item->productVariant?->name ?? null);
                                            $itemBatches = $item->batchAllocations->pluck('batch_no')->filter()->unique()->values();
                                            $returnedQtyForItem = $item->returnItems
                                                ->filter(fn ($retItem) => in_array($retItem->returnRequest?->status, \App\Support\OrderFlow::ACTIVE_RETURN_STATUSES, true))
                                                ->sum('quantity');
                                        @endphp
                                        <tr>
                                            <td class="ps-24">
                                                <div class="d-flex align-items-center gap-2">
                                                    <img src="{{ $itemFirstImage ? asset('storage/' . $itemFirstImage->image_path) : asset('assets/images/logo-icon.png') }}"
                                                        class="w-40-px h-40-px radius-8 border object-fit-cover" alt="{{ $item->product_name }}">
                                                    <div>
                                                        <div class="fw-medium text-dark">{{ $item->product_name }}</div>
                                                        @if ($vName && $vName !== $item->product_name)
                                                            <small class="text-secondary-light d-block">{{ $vName }}</small>
                                                        @endif
                                                    </div>
                                                </div>
                                            </td>
                                            <td>
                                                @if ($itemBatches->isNotEmpty())
                                                    <div class="d-flex flex-wrap gap-1">
                                                        @foreach ($itemBatches as $bNo)
                                                            <span class="badge bg-info-50 text-info-700 border border-info-200 text-xs">{{ $bNo }}</span>
                                                        @endforeach
                                                    </div>
                                                @else
                                                    <span class="text-secondary-light text-xs">—</span>
                                                @endif
                                            </td>
                                            <td>INR {{ number_format((float) $item->unit_price, 2) }}</td>
                                            <td>{{ $item->quantity }}</td>
                                            <td><span class="fw-bold">{{ $returnedQtyForItem }}</span></td>
                                            <td class="text-end pe-24 fw-bold text-dark">INR {{ number_format((float) $item->line_total, 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        {{-- Right Sticky Moderation Sidebar --}}
        <div class="col-xl-4">
            <div class="return-detail-sidebar d-flex flex-column gap-4">

                {{-- Moderation & Refund Control --}}
                <div class="card border-0 radius-12">
                    <div class="card-header bg-base border-bottom py-16 px-20">
                        <h6 class="card-title mb-0 fw-bold">Moderation &amp; Refund</h6>
                    </div>
                    <div class="card-body p-20">
                        <form action="{{ route('admin.ecommerce.order-returns.update', $orderReturn) }}" method="POST">
                            @csrf
                            @method('PUT')
                            <div class="mb-3">
                                <label class="form-label text-sm fw-semibold">Return Status</label>
                                <select name="status" class="form-select" required>
                                    @foreach (\App\Support\OrderFlow::RETURN_STATUSES as $statusOption)
                                        <option value="{{ $statusOption }}" {{ $orderReturn->status === $statusOption ? 'selected' : '' }}>
                                            {{ \App\Support\OrderFlow::returnStatusLabel($statusOption) }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="mb-3">
                                <label class="form-label text-sm fw-semibold">Refund Amount (INR)</label>
                                <input type="number" step="0.01" min="0" name="refund_amount" class="form-control"
                                    value="{{ $orderReturn->refund_amount }}" required>
                                <small class="text-secondary-light d-block mt-1">
                                    Order grand total: INR {{ number_format((float) ($orderReturn->order?->grand_total ?? 0), 2) }}
                                </small>
                            </div>

                            <div class="mb-3 p-12 rounded-8 border bg-light">
                                <div class="form-check form-switch m-0">
                                    <input type="hidden" name="restock_to_batch" value="0">
                                    <input class="form-check-input" type="checkbox" name="restock_to_batch" value="1" id="restockToBatchSwitch"
                                        {{ old('restock_to_batch', $orderReturn->restock_to_batch) ? 'checked' : '' }}
                                        {{ $orderReturn->restocked_at ? 'disabled' : '' }}>
                                    <label class="form-check-label fw-semibold text-sm" for="restockToBatchSwitch">
                                        Restock to Original Batch(es)
                                    </label>
                                </div>
                                <small class="text-secondary-light d-block mt-1">
                                    @if ($orderReturn->restocked_at)
                                        Restocked on {{ $orderReturn->restocked_at->format('d M Y, h:i A') }}.
                                    @else
                                        Enable when marking Completed if seal is intact and batch is unexpired.
                                    @endif
                                </small>
                            </div>

                            <div class="mb-3">
                                <label class="form-label text-sm fw-semibold">Admin Internal Note</label>
                                <textarea name="admin_note" class="form-control" rows="3"
                                    placeholder="Add inspection, pickup, or refund notes...">{{ $orderReturn->admin_note }}</textarea>
                            </div>

                            <button type="submit" class="btn btn-primary-600 w-100">Update Return Status</button>
                        </form>
                    </div>
                </div>

                {{-- COD Refund Payout Destination --}}
                @if (strtolower((string) $orderReturn->order?->payment_method) === 'cod')
                    @php
                        $codPayout = $orderReturn->refund_payout_snapshot ?: $orderReturn->order?->user?->fullRefundPayoutSnapshot();
                    @endphp
                    <div class="card border-0 radius-12">
                        <div class="card-header bg-base border-bottom py-16 px-20">
                            <h6 class="card-title mb-0 fw-bold">COD Refund Payout Details</h6>
                        </div>
                        <div class="card-body p-20 text-sm">
                            @if (!empty($codPayout))
                                @if (($codPayout['method'] ?? '') === 'upi')
                                    <div><span class="text-secondary-light">Method:</span> <strong>UPI</strong></div>
                                    <div class="mt-1"><span class="text-secondary-light">UPI ID:</span> <code>{{ $codPayout['upi_id'] ?? '' }}</code></div>
                                @else
                                    <div><span class="text-secondary-light">Method:</span> <strong>Bank Transfer</strong></div>
                                    <div class="mt-1"><span class="text-secondary-light">Holder:</span> <strong>{{ $codPayout['account_name'] ?? '' }}</strong></div>
                                    <div><span class="text-secondary-light">Bank:</span> {{ $codPayout['bank_name'] ?? '' }}</div>
                                    <div><span class="text-secondary-light">Account No:</span> <code>{{ $codPayout['account_number'] ?? '' }}</code></div>
                                    <div><span class="text-secondary-light">IFSC:</span> <code>{{ $codPayout['ifsc'] ?? '' }}</code></div>
                                @endif
                            @else
                                <span class="text-warning-600 fw-medium">Customer has not added UPI or bank refund details yet.</span>
                            @endif
                        </div>
                    </div>
                @endif

                {{-- Customer & Order Summary --}}
                <div class="card border-0 radius-12">
                    <div class="card-header bg-base border-bottom py-16 px-20">
                        <h6 class="card-title mb-0 fw-bold">Customer &amp; Order Info</h6>
                    </div>
                    <div class="card-body p-20 d-flex flex-column gap-3 text-sm">
                        <div class="d-flex align-items-center gap-3">
                            <div class="w-40-px h-40-px radius-circle bg-primary-100 d-flex align-items-center justify-content-center text-primary-600 fw-bold flex-shrink-0">
                                {{ $avatarInitial }}
                            </div>
                            <div class="min-w-0">
                                <div class="fw-semibold text-dark text-truncate">
                                    @if ($orderReturn->order?->user_id && auth('admin')->user()?->canAny(['view customers', 'manage customers']))
                                        <a href="{{ route('admin.ecommerce.customers.show', $orderReturn->order->user_id) }}" class="text-primary-600">
                                            {{ $customerName }}
                                        </a>
                                    @else
                                        {{ $customerName }}
                                    @endif
                                </div>
                                <div class="text-secondary-light text-truncate">{{ $customerEmail }}</div>
                                @if ($customerPhone)
                                    <div class="text-secondary-light">{{ $customerPhone }}</div>
                                @endif
                            </div>
                        </div>

                        @if ($orderReturn->order)
                            <div class="pt-2 border-top d-flex flex-column gap-1">
                                <div><strong>Order #:</strong> #{{ $orderReturn->order->order_number }}</div>
                                <div><strong>Payment:</strong> {{ strtoupper($orderReturn->order->payment_method) }} · {{ ucfirst(str_replace('_', ' ', $orderReturn->order->payment_status)) }}</div>
                                <div><strong>Order Total:</strong> INR {{ number_format((float) $orderReturn->order->grand_total, 2) }}</div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
