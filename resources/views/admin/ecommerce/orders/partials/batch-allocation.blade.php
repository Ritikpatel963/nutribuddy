{{-- Admin order page: Card-based Batch Selection & Traceability (zero horizontal scroll, FEFO 1-click auto-pick). --}}
@php
    $canManageOrders = auth('admin')->user()?->can('manage orders') ?? false;
    $isClosedOrder = in_array($order->status, ['cancelled', 'returned'], true);
    $hasAnyRequirements = $batchRequirements->isNotEmpty();
    $hasBatchTrackedItems = $batchRequirements->contains(fn ($req) => $req['requires_batch_allocation']);
@endphp

@if ($hasAnyRequirements)
    <div class="card border-0 radius-12 {{ ! $batchStatus['complete'] && $hasBatchTrackedItems ? 'border border-warning' : '' }}" id="batchAllocationCard">
        <div class="card-header bg-base border-bottom py-16 px-24 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h5 class="card-title mb-0">Batch Fulfillment &amp; Traceability</h5>
                <small class="text-secondary-light">Select warehouse batch quantities per item (sorted earliest expiry first).</small>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                @if (! $hasBatchTrackedItems)
                    <span class="badge bg-light text-dark border">Non-Batch Stock</span>
                @elseif ($batchStatus['complete'])
                    <span class="badge bg-success-100 text-success-600">All Batches Allocated</span>
                @else
                    <span class="badge bg-warning-100 text-warning-600">Allocation Required</span>
                @endif

                @if ($canManageOrders && ! $isClosedOrder && $hasBatchTrackedItems)
                    <button type="button" class="btn btn-sm btn-outline-primary-600 d-inline-flex align-items-center gap-1" id="autoPickFefoAllBtn">
                        <iconify-icon icon="lucide:wand-2" style="font-size:14px;"></iconify-icon> Auto-Pick Earliest Expiry
                    </button>
                @endif
            </div>
        </div>

        <div class="card-body p-20">
            @if (! $batchStatus['complete'] && ! $isClosedOrder && $hasBatchTrackedItems)
                <div class="alert alert-warning py-2 px-3 mb-3 text-sm d-flex align-items-start gap-2">
                    <iconify-icon icon="lucide:alert-triangle" class="mt-1 flex-shrink-0"></iconify-icon>
                    <div>
                        Pending batches for <strong>{{ implode(', ', $batchStatus['missing']) }}</strong> before packing or Shiprocket dispatch.
                    </div>
                </div>
            @endif

            <form method="POST" action="{{ route('admin.ecommerce.orders.batches.allocate', $order) }}" id="batchAllocationForm">
                @csrf
                @method('PUT')

                <div class="d-flex flex-column gap-3">
                    @foreach ($batchRequirements as $req)
                        @php
                            $itemId = $req['order_item']->id;
                            $compKey = $req['component_key'];
                            $activeAllocs = $req['allocations'];
                            $eligibleBatches = $req['eligible_batches'];
                            $allBatches = $req['all_batches'];
                            $requiredQty = (int) $req['required_qty'];
                            $allocatedQty = (int) $req['allocated_qty'];
                            $isComplete = $allocatedQty >= $requiredQty;
                        @endphp

                        <div class="border radius-12 p-16 bg-light-subtle batch-component-card" data-required="{{ $requiredQty }}">
                            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                                <div class="min-w-0">
                                    <div class="fw-bold text-dark">{{ $req['component_name'] }}</div>
                                    <div class="d-flex flex-wrap align-items-center gap-2 mt-1">
                                        @if ($req['is_combo_child'])
                                            <span class="badge bg-primary-50 text-primary-600 text-xs">
                                                Combo Item: {{ $req['parent_combo_name'] }}
                                            </span>
                                        @endif
                                        @if ($req['sku'])
                                            <small class="text-secondary-light">SKU: <code>{{ $req['sku'] }}</code></small>
                                        @endif
                                    </div>
                                </div>

                                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                                    <span class="badge bg-light text-dark border">Required: {{ $requiredQty }}</span>
                                    <span class="badge {{ $isComplete ? 'bg-success-100 text-success-600' : 'bg-warning-100 text-warning-600' }} component-allocated-badge">
                                        Picked: <span class="component-picked-val">{{ $allocatedQty }}</span> / {{ $requiredQty }}
                                    </span>
                                </div>
                            </div>

                            @if ($activeAllocs->isNotEmpty())
                                <div class="d-flex flex-wrap gap-2 mb-3">
                                    @foreach ($activeAllocs as $alloc)
                                        <a href="{{ route('admin.ecommerce.inventory.batches.show', $alloc->inventory_batch_id) }}"
                                            class="badge bg-success-50 text-success-700 border border-success-200 text-decoration-none py-1 px-2">
                                            ✓ {{ $alloc->batch_no }} · {{ $alloc->quantity }} pcs
                                            (Exp {{ $alloc->expiry_date?->format('d M Y') }})
                                        </a>
                                    @endforeach
                                </div>
                            @endif

                            @if (! $req['requires_batch_allocation'] && $allBatches->isEmpty())
                                <div class="text-secondary-light text-sm">Managed via standard stock (no batch required).</div>
                            @elseif ($isClosedOrder || ! $canManageOrders)
                                <div class="text-secondary-light text-sm">Allocation locked for {{ $order->status }} order.</div>
                            @elseif ($eligibleBatches->isEmpty())
                                <div class="text-danger-600 text-sm fw-semibold">No active unexpired batches with available stock found.</div>
                            @else
                                <div class="d-flex flex-column gap-2">
                                    @foreach ($eligibleBatches as $batch)
                                        @php
                                            $currentPicked = (int) ($activeAllocs->firstWhere('inventory_batch_id', $batch->id)?->quantity ?? 0);
                                            $maxPickable = (int) $batch->qty_available + $currentPicked;
                                            $inputMax = min($requiredQty, $maxPickable);
                                        @endphp
                                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-12 rounded-8 border bg-base batch-lot-row">
                                            <div class="min-w-0">
                                                <div class="d-flex flex-wrap align-items-center gap-2">
                                                    <span class="fw-bold text-dark">{{ $batch->batch_no }}</span>
                                                    <span class="badge bg-info-100 text-info-600 text-xs">{{ $maxPickable }} avail</span>
                                                    @if ($batch->isExpiringSoon(30))
                                                        <span class="badge bg-warning-100 text-warning-600 text-xs">Expiring soon</span>
                                                    @endif
                                                </div>
                                                <small class="text-secondary-light d-block mt-1">
                                                    Exp: <strong class="text-dark">{{ $batch->expiry_date?->format('d M Y') ?? 'N/A' }}</strong>
                                                    · Mfg: {{ $batch->mfg_date?->format('d M Y') ?? 'N/A' }}
                                                    · {{ $batch->manufacturer_name }}
                                                </small>
                                            </div>

                                            <div class="d-flex align-items-center gap-2 flex-shrink-0 ms-auto">
                                                <button type="button"
                                                    class="btn btn-xs btn-outline-secondary py-1 px-2 batch-fill-btn"
                                                    data-max="{{ $inputMax }}"
                                                    title="Fill remaining required units from this batch">
                                                    Fill
                                                </button>
                                                <div class="input-group input-group-sm" style="width: 112px;">
                                                    <span class="input-group-text bg-light">Qty</span>
                                                    <input type="number"
                                                        name="allocations[{{ $itemId }}][{{ $compKey }}][{{ $batch->id }}]"
                                                        value="{{ old("allocations.{$itemId}.{$compKey}.{$batch->id}", $currentPicked) }}"
                                                        min="0"
                                                        max="{{ $inputMax }}"
                                                        data-max="{{ $inputMax }}"
                                                        class="form-control text-center fw-bold batch-qty-input"
                                                        aria-label="Pick quantity for {{ $batch->batch_no }}">
                                                </div>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                @if ($canManageOrders && ! $isClosedOrder && $hasBatchTrackedItems)
                    <div class="mt-16 pt-16 border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <small class="text-secondary-light" id="batchAllocationHint">
                            Pick exact required quantities above, then save to confirm batch traceability.
                        </small>
                        <button type="submit" class="btn btn-primary-600">Save Manual Batch Allocation</button>
                    </div>
                @endif
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const container = document.getElementById('batchAllocationCard');
            if (!container) return;

            function refreshComponentCard(card) {
                const required = Number(card.dataset.required || 0);
                const inputs = Array.from(card.querySelectorAll('.batch-qty-input'));
                const total = inputs.reduce((sum, input) => sum + Math.max(0, Number(input.value || 0)), 0);

                const valEl = card.querySelector('.component-picked-val');
                const badgeEl = card.querySelector('.component-allocated-badge');
                if (valEl) valEl.textContent = String(total);
                if (badgeEl) {
                    badgeEl.className = 'badge component-allocated-badge ' +
                        (total === required
                            ? 'bg-success-100 text-success-600'
                            : (total > required ? 'bg-danger-100 text-danger-600' : 'bg-warning-100 text-warning-600'));
                }
            }

            function autoPickCard(card) {
                const required = Number(card.dataset.required || 0);
                const inputs = Array.from(card.querySelectorAll('.batch-qty-input'));
                let remaining = required;
                inputs.forEach(function(input) {
                    const maxVal = Number(input.dataset.max || input.max || 0);
                    const take = Math.max(0, Math.min(remaining, maxVal));
                    input.value = String(take);
                    remaining -= take;
                });
                refreshComponentCard(card);
            }

            container.querySelectorAll('.batch-qty-input').forEach(function(input) {
                input.addEventListener('input', function() {
                    const card = input.closest('.batch-component-card');
                    if (card) refreshComponentCard(card);
                });
            });

            container.querySelectorAll('.batch-fill-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    const card = btn.closest('.batch-component-card');
                    const row = btn.closest('.batch-lot-row');
                    const targetInput = row?.querySelector('.batch-qty-input');
                    if (!card || !targetInput) return;

                    const required = Number(card.dataset.required || 0);
                    const otherTotal = Array.from(card.querySelectorAll('.batch-qty-input'))
                        .filter((inp) => inp !== targetInput)
                        .reduce((sum, inp) => sum + Math.max(0, Number(inp.value || 0)), 0);

                    const needed = Math.max(0, required - otherTotal);
                    const maxCap = Number(targetInput.dataset.max || targetInput.max || 0);
                    targetInput.value = String(Math.min(needed, maxCap));
                    refreshComponentCard(card);
                });
            });

            const autoPickAllBtn = document.getElementById('autoPickFefoAllBtn');
            if (autoPickAllBtn) {
                autoPickAllBtn.addEventListener('click', function() {
                    container.querySelectorAll('.batch-component-card').forEach(autoPickCard);
                });
            }
        });
    </script>
@endif
