{{-- Admin order page: Manual Batch Selection & Traceability (single items + expanded combo items). --}}
@php
    $canManageOrders = auth('admin')->user()?->can('manage orders') ?? false;
    $isClosedOrder = in_array($order->status, ['cancelled', 'returned'], true);
    $hasAnyRequirements = $batchRequirements->isNotEmpty();
    $hasBatchTrackedItems = $batchRequirements->contains(fn ($req) => $req['requires_batch_allocation']);
@endphp

@if ($hasAnyRequirements)
<div class="card border {{ ! $batchStatus['complete'] && $hasBatchTrackedItems ? 'border-warning' : '' }}">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h5 class="card-title mb-0">Batch Fulfillment &amp; Traceability</h5>
            <small class="text-secondary-light">Manually select warehouse batch(es) for each item &amp; combo component during order processing.</small>
        </div>
        @if (! $hasBatchTrackedItems)
            <span class="badge bg-light text-dark border">Legacy / Non-Batch Stock</span>
        @elseif ($batchStatus['complete'])
            <span class="badge bg-success-focus text-success-main">Batches Allocated</span>
        @else
            <span class="badge bg-warning-focus text-warning-main">Batch Selection Required Before Packing / Shipping</span>
        @endif
    </div>
    <div class="card-body">
        @if (! $batchStatus['complete'] && ! $isClosedOrder)
            <div class="alert alert-warning py-2 px-3 mb-3 text-sm">
                Missing batch allocation for: <strong>{{ implode(', ', $batchStatus['missing']) }}</strong>.
                Orders containing batch-tracked items cannot be moved to <strong>Packed / Shipped / Delivered</strong> or pushed to Shiprocket until complete.
            </div>
        @endif

        <form method="POST" action="{{ route('admin.ecommerce.orders.batches.allocate', $order) }}">
            @csrf
            @method('PUT')

            <div class="table-responsive">
                <table class="table bordered-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Component Product / Variant</th>
                            <th style="width: 90px;">Required</th>
                            <th style="width: 90px;">Allocated</th>
                            <th>Manual Batch Selection (Batch No. · Exp · Mfr · Avail)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($batchRequirements as $req)
                            @php
                                $itemId = $req['order_item']->id;
                                $compKey = $req['component_key'];
                                $activeAllocs = $req['allocations'];
                                $eligibleBatches = $req['eligible_batches'];
                                $allBatches = $req['all_batches'];
                            @endphp
                            <tr>
                                <td>
                                    <div class="fw-semibold text-dark">{{ $req['component_name'] }}</div>
                                    @if ($req['is_combo_child'])
                                        <span class="badge bg-primary-50 text-primary-600 text-xs mt-1">
                                            Combo Item: {{ $req['parent_combo_name'] }}
                                        </span>
                                    @endif
                                    @if ($req['sku'])
                                        <div><small class="text-secondary-light">SKU: <code>{{ $req['sku'] }}</code></small></div>
                                    @endif

                                    @if ($activeAllocs->isNotEmpty())
                                        <div class="mt-2 d-flex flex-column gap-1">
                                            @foreach ($activeAllocs as $alloc)
                                                <small class="text-success-main">
                                                    Picked <strong>{{ $alloc->quantity }}</strong> from
                                                    <a href="{{ route('admin.ecommerce.inventory.batches.show', $alloc->inventory_batch_id) }}" class="fw-bold text-decoration-underline">{{ $alloc->batch_no }}</a>
                                                    (Mfg: {{ $alloc->mfg_date?->format('d M Y') }} · Exp: {{ $alloc->expiry_date?->format('d M Y') }} · {{ $alloc->manufacturer_name }})
                                                </small>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                                <td class="fw-bold">{{ $req['required_qty'] }}</td>
                                <td>
                                    <span class="badge {{ $req['allocated_qty'] >= $req['required_qty'] ? 'bg-success-focus text-success-main' : 'bg-warning-focus text-warning-main' }}">
                                        {{ $req['allocated_qty'] }} / {{ $req['required_qty'] }}
                                    </span>
                                </td>
                                <td>
                                    @if (! $req['requires_batch_allocation'] && $allBatches->isEmpty())
                                        <span class="text-secondary-light text-sm">Managed via flat stock (no batches added).</span>
                                    @elseif ($isClosedOrder || ! $canManageOrders)
                                        <span class="text-secondary-light text-sm">Allocation locked for {{ $order->status }} order.</span>
                                    @elseif ($eligibleBatches->isEmpty())
                                        <span class="text-danger-main text-sm fw-semibold">No unexpired active batches with available stock found.</span>
                                    @else
                                        <div class="d-flex flex-column gap-2">
                                            @foreach ($eligibleBatches as $batch)
                                                @php
                                                    $currentPicked = (int) ($activeAllocs->firstWhere('inventory_batch_id', $batch->id)?->quantity ?? 0);
                                                    $maxPickable = (int) $batch->qty_available + $currentPicked;
                                                @endphp
                                                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-2 rounded border bg-light">
                                                    <div class="text-sm">
                                                        <strong>{{ $batch->batch_no }}</strong>
                                                        <span class="text-secondary-light">
                                                            · Exp: {{ $batch->expiry_date?->format('d M Y') }}
                                                            · Mfg: {{ $batch->mfg_date?->format('d M Y') }}
                                                            · {{ $batch->manufacturer_name }}
                                                            · <strong>Avail: {{ $maxPickable }}</strong>
                                                        </span>
                                                    </div>
                                                    <div style="width: 95px;">
                                                        <input type="number"
                                                            name="allocations[{{ $itemId }}][{{ $compKey }}][{{ $batch->id }}]"
                                                            value="{{ old("allocations.{$itemId}.{$compKey}.{$batch->id}", $currentPicked) }}"
                                                            min="0"
                                                            max="{{ min((int) $req['required_qty'], $maxPickable) }}"
                                                            class="form-control form-control-sm text-center"
                                                            aria-label="Pick quantity for {{ $batch->batch_no }}">
                                                    </div>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($canManageOrders && ! $isClosedOrder && $hasBatchTrackedItems)
                <div class="mt-3 d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary-600">Save Manual Batch Allocation</button>
                </div>
            @endif
        </form>
    </div>
</div>
@endif
