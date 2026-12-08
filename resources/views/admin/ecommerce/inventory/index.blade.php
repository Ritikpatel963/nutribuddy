@extends('layouts.admin')
@php
    $title = 'Inventory & Batches';
    $subTitle = 'Ecommerce / Production Batch Master & SKU Inventory';
@endphp

@section('content')

    <div class="row row-cols-xl-5 row-cols-sm-2 row-cols-1 g-3 mb-24">
        <div class="col">
            <div class="card border-0 radius-12 h-100">
                <div class="card-body p-20">
                    <span class="text-secondary-light text-sm fw-medium">Active Production Batches</span>
                    <h4 class="mb-0 mt-2 fw-bold text-primary-600">{{ number_format($kpis['master_batches']) }}</h4>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card border-0 radius-12 h-100">
                <div class="card-body p-20">
                    <span class="text-secondary-light text-sm fw-medium">Active SKU Batch Lines</span>
                    <h4 class="mb-0 mt-2 fw-bold text-info-main">{{ number_format($kpis['active_batches']) }}</h4>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card border-0 radius-12 h-100">
                <div class="card-body p-20">
                    <span class="text-secondary-light text-sm fw-medium">Sellable Units (Unexpired)</span>
                    <h4 class="mb-0 mt-2 fw-bold text-success-main">{{ number_format($kpis['sellable_units']) }}</h4>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card border-0 radius-12 h-100">
                <div class="card-body p-20">
                    <span class="text-secondary-light text-sm fw-medium">Expiring Within Alert Window</span>
                    <h4 class="mb-0 mt-2 fw-bold text-warning-main">{{ number_format($kpis['expiring_soon']) }}</h4>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card border-0 radius-12 h-100">
                <div class="card-body p-20">
                    <span class="text-secondary-light text-sm fw-medium">Expired Blocked Units</span>
                    <h4 class="mb-0 mt-2 fw-bold text-danger-main">{{ number_format($kpis['expired_units']) }}</h4>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h5 class="card-title mb-0">Manufacturing Batch Runs</h5>
                <small class="text-secondary-light">Multi-product production lots; quarantining blocks all linked SKUs.</small>
            </div>
            @can('manage products', 'admin')
                <button type="button" class="btn btn-primary-600 d-inline-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#createMasterBatchModal">
                    <iconify-icon icon="lucide:layers" class="text-lg"></iconify-icon>
                    Create / Append Production Batch
                </button>
            @endcan
        </div>

        <div class="card-body p-24">
            <form method="GET" action="{{ route('admin.ecommerce.inventory.index') }}" class="row g-3 mb-20 align-items-end">
                <div class="col-lg-4 col-md-6">
                    <label class="form-label text-sm">Search Batch No. / Manufacturer / Product / SKU</label>
                    <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="e.g. NB-2026-01 or NutriLabs">
                </div>
                <div class="col-lg-3 col-md-6">
                    <label class="form-label text-sm">Product</label>
                    <select name="product_id" class="form-select">
                        <option value="0">All Individual Products</option>
                        @foreach ($products as $prod)
                            <option value="{{ $prod->id }}" {{ $selectedProductId === $prod->id ? 'selected' : '' }}>
                                {{ $prod->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-lg-3 col-md-6">
                    <label class="form-label text-sm">Expiry / Status</label>
                    <select name="expiry_status" class="form-select">
                        <option value="all" {{ $expiryStatus === 'all' ? 'selected' : '' }}>All Batch Lines</option>
                        <option value="valid" {{ $expiryStatus === 'valid' ? 'selected' : '' }}>Valid (Unexpired)</option>
                        <option value="expiring_soon" {{ $expiryStatus === 'expiring_soon' ? 'selected' : '' }}>Expiring Soon (Product Alert Window)</option>
                        <option value="expired" {{ $expiryStatus === 'expired' ? 'selected' : '' }}>Expired (Blocked)</option>
                        <option value="quarantined" {{ $expiryStatus === 'quarantined' ? 'selected' : '' }}>Quarantined / Inactive</option>
                    </select>
                </div>
                <div class="col-lg-2 col-md-6 d-flex gap-2">
                    <button type="submit" class="btn btn-primary-600 w-100">Filter</button>
                    <a href="{{ route('admin.ecommerce.inventory.index') }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table bordered-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Batch No.</th>
                            <th>Manufacturer &amp; Dates</th>
                            <th>Products Included</th>
                            <th>Total Units (Avail / Alloc / Recv)</th>
                            <th>Master Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($masterBatches as $master)
                            @php
                                $mStatus = $master->expiryStatus();
                            @endphp
                            <tr>
                                <td>
                                    <a href="{{ route('admin.ecommerce.inventory.masters.show', $master) }}" class="fw-bold text-primary-600">
                                        {{ $master->batch_no }}
                                    </a>
                                    <div><small class="text-secondary-light">{{ $master->items_count }} SKU(s)</small></div>
                                </td>
                                <td>
                                    <div class="fw-semibold text-dark">{{ $master->manufacturer_name }}</div>
                                    <small class="text-secondary-light">
                                        Mfg: {{ $master->mfg_date?->format('d M Y') }} · Default Exp: {{ $master->default_expiry_date?->format('d M Y') }}
                                    </small>
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        @foreach ($master->items->take(4) as $line)
                                            <span class="badge bg-light text-dark border text-xs">
                                                {{ $line->product?->name ?? 'Product' }}{{ $line->productVariant ? ' ('.$line->productVariant->name.')' : '' }}: {{ $line->qty_available }}/{{ $line->qty_received }}
                                            </span>
                                        @endforeach
                                        @if ($master->items->count() > 4)
                                            <span class="badge bg-info-focus text-info-main text-xs">+{{ $master->items->count() - 4 }} more</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <strong>{{ number_format((int) ($master->total_available_qty ?? 0)) }}</strong>
                                    <span class="text-secondary-light text-sm">
                                        / {{ number_format((int) ($master->total_allocated_qty ?? 0)) }} alloc / {{ number_format((int) ($master->total_received_qty ?? 0)) }} recv
                                    </span>
                                </td>
                                <td>
                                    @if (! $master->is_active)
                                        <span class="badge bg-neutral-200 text-dark">Master Quarantined</span>
                                    @elseif ($mStatus === 'expired')
                                        <span class="badge bg-danger-focus text-danger-main">Expired</span>
                                    @elseif ($mStatus === 'expiring_soon')
                                        <span class="badge bg-warning-focus text-warning-main">Expiring Soon</span>
                                    @else
                                        <span class="badge bg-success-focus text-success-main">Active</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        <a href="{{ route('admin.ecommerce.inventory.masters.show', $master) }}" class="btn btn-sm btn-outline-primary">
                                            Manage &amp; Trace
                                        </a>
                                        @can('manage products', 'admin')
                                            <form method="POST" action="{{ route('admin.ecommerce.inventory.masters.toggle', $master) }}" class="d-inline">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="btn btn-sm {{ $master->is_active ? 'btn-outline-warning' : 'btn-outline-success' }}">
                                                    {{ $master->is_active ? 'Quarantine Lot' : 'Activate Lot' }}
                                                </button>
                                            </form>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-4 text-secondary-light">
                                    No manufacturing batches created yet. Click <strong>Create / Append Production Batch</strong> to inward batch stock.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-16">
                {{ $masterBatches->links() }}
            </div>
        </div>
    </div>

    <div class="card border-0 radius-12">
        <div class="card-header bg-base border-bottom py-16 px-24">
            <h5 class="card-title mb-0">SKU-Level Batch Inventory &amp; Expiry Control</h5>
            <small class="text-secondary-light">
                Storefront &amp; variant stock equals the combined available units from active unexpired lines (<code>expiry_date &gt; today{{ $minShelfDays > 0 ? ' + '.$minShelfDays.'d' : '' }}</code>).
            </small>
        </div>

        <div class="card-body p-24">
            <div class="table-responsive">
                <table class="table bordered-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Product &amp; Variant</th>
                            <th>Batch No.</th>
                            <th>Manufacturer</th>
                            <th>Mfg / Expiry</th>
                            <th>Status</th>
                            <th>Qty (Avail / Alloc / Recv)</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($batches as $batch)
                            @php
                                $alertDays = $batch->product?->effectiveExpiryAlertDays() ?? 30;
                                $statusKey = $batch->expiryStatus($alertDays);
                                $daysLeft = $batch->expiry_date
                                    ? \Illuminate\Support\Carbon::today()->diffInDays($batch->expiry_date->copy()->startOfDay(), false)
                                    : null;
                                $isEffectiveActive = $batch->isEffectivelyActive();
                            @endphp
                            <tr>
                                <td>
                                    <div class="fw-semibold text-dark">{{ $batch->product?->name ?? 'Deleted Product' }}</div>
                                    <small class="text-secondary-light">
                                        {{ $batch->productVariant?->name ?? 'Default Unit' }}
                                        @if ($batch->productVariant?->sku || $batch->product?->sku)
                                            · <code>{{ $batch->productVariant?->sku ?? $batch->product?->sku }}</code>
                                        @endif
                                    </small>
                                </td>
                                <td>
                                    @if ($batch->manufacturingBatch)
                                        <a href="{{ route('admin.ecommerce.inventory.masters.show', $batch->manufacturingBatch) }}" class="fw-bold text-primary-600">
                                            {{ $batch->batch_no }}
                                        </a>
                                    @else
                                        <a href="{{ route('admin.ecommerce.inventory.batches.show', $batch) }}" class="fw-bold text-primary-600">
                                            {{ $batch->batch_no }}
                                        </a>
                                    @endif
                                </td>
                                <td>{{ $batch->manufacturer_name }}</td>
                                <td>
                                    <div class="text-sm">Mfg: <strong>{{ $batch->mfg_date?->format('d M Y') }}</strong></div>
                                    <div class="text-sm {{ $statusKey === 'expired' ? 'text-danger-main fw-bold' : ($statusKey === 'expiring_soon' ? 'text-warning-main fw-semibold' : 'text-secondary-light') }}">
                                        Exp: {{ $batch->expiry_date?->format('d M Y') }}
                                        @if ($daysLeft !== null && $daysLeft > 0)
                                            ({{ $daysLeft }}d)
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    @if (! $isEffectiveActive)
                                        <span class="badge bg-neutral-200 text-dark">Quarantined</span>
                                    @elseif ($statusKey === 'expired')
                                        <span class="badge bg-danger-focus text-danger-main">Expired · Blocked</span>
                                    @elseif ($statusKey === 'expiring_soon')
                                        <span class="badge bg-warning-focus text-warning-main">Expiring Soon</span>
                                    @else
                                        <span class="badge bg-success-focus text-success-main">Valid</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="fw-bold text-dark">{{ number_format($batch->qty_available) }}</span>
                                    <span class="text-secondary-light text-sm">
                                        / {{ number_format($batch->qty_allocated) }} alloc / {{ number_format($batch->qty_received) }} total
                                    </span>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1 align-items-center">
                                        <a href="{{ route('admin.ecommerce.inventory.batches.show', $batch) }}" class="btn btn-sm btn-outline-info">
                                            Trace Orders
                                        </a>
                                        @can('manage products', 'admin')
                                            <button type="button"
                                                class="btn btn-sm btn-outline-primary edit-batch-btn"
                                                data-bs-toggle="modal"
                                                data-bs-target="#editBatchModal"
                                                data-action="{{ route('admin.ecommerce.inventory.batches.update', $batch) }}"
                                                data-batch-no="{{ $batch->batch_no }}"
                                                data-mfg-date="{{ $batch->mfg_date?->format('Y-m-d') }}"
                                                data-expiry-date="{{ $batch->expiry_date?->format('Y-m-d') }}"
                                                data-manufacturer="{{ $batch->manufacturer_name }}"
                                                data-qty-received="{{ $batch->qty_received }}"
                                                data-qty-allocated="{{ $batch->qty_allocated }}"
                                                data-active="{{ $batch->is_active ? '1' : '0' }}"
                                                data-notes="{{ $batch->notes }}">
                                                Edit
                                            </button>
                                            <form method="POST" action="{{ route('admin.ecommerce.inventory.batches.toggle', $batch) }}" class="d-inline">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="btn btn-sm {{ $batch->is_active ? 'btn-outline-warning' : 'btn-outline-success' }}">
                                                    {{ $batch->is_active ? 'Quarantine' : 'Activate' }}
                                                </button>
                                            </form>
                                            @if ($batch->qty_allocated === 0 && ! $batch->allocations()->exists())
                                                <form method="POST" action="{{ route('admin.ecommerce.inventory.batches.destroy', $batch) }}" class="d-inline" onsubmit="return confirm('Delete unused batch line {{ $batch->batch_no }}?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                                </form>
                                            @endif
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-4 text-secondary-light">
                                    No batch items found matching your filters.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-20">
                {{ $batches->links() }}
            </div>
        </div>
    </div>

    @can('manage products', 'admin')
        <!-- Create / Append Multi-Product Production Batch Modal -->
        <div class="modal fade" id="createMasterBatchModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-xl">
                <div class="modal-content">
                    <form method="POST" action="{{ route('admin.ecommerce.inventory.masters.store') }}">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title">Create / Append Multi-Product Production Batch</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="p-3 rounded border bg-light mb-3">
                                <div class="row g-3">
                                    <div class="col-md-12">
                                        <label class="form-label fw-bold">Batch Mode</label>
                                        <div class="d-flex flex-wrap gap-4">
                                            <label class="d-flex align-items-center gap-2 cursor-pointer">
                                                <input type="radio" name="batch_mode_toggle" value="new" class="form-check-input" checked>
                                                <span>Create New Production Batch</span>
                                            </label>
                                            <label class="d-flex align-items-center gap-2 cursor-pointer">
                                                <input type="radio" name="batch_mode_toggle" value="existing" class="form-check-input" {{ $existingMasters->isEmpty() ? 'disabled' : '' }}>
                                                <span>Add Stock Into Existing Batch</span>
                                            </label>
                                        </div>
                                    </div>

                                    <div class="col-md-12" id="existingMasterSelectorWrap" style="display: none;">
                                        <label class="form-label">Select Existing Batch <span class="text-danger">*</span></label>
                                        <select name="existing_batch_id" id="existingMasterSelect" class="form-select">
                                            <option value="">-- Choose Batch --</option>
                                            @foreach ($existingMasters as $em)
                                                <option value="{{ $em->id }}"
                                                    data-mfg="{{ $em->mfg_date?->format('Y-m-d') }}"
                                                    data-exp="{{ $em->default_expiry_date?->format('Y-m-d') }}"
                                                    data-mfr="{{ $em->manufacturer_name }}">
                                                    {{ $em->batch_no }} — {{ $em->manufacturer_name }} (Mfg: {{ $em->mfg_date?->format('d M Y') }} · Default Exp: {{ $em->default_expiry_date?->format('d M Y') }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>

                                <div class="row g-3 mt-1" id="newMasterHeaderFields">
                                    <div class="col-md-3">
                                        <label class="form-label">Batch No. <span class="text-danger">*</span></label>
                                        <input type="text" name="batch_no" id="masterBatchNoInput" value="{{ old('batch_no') }}" class="form-control text-uppercase" maxlength="100" required placeholder="e.g. NB-2026-DEC-01">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Manufacturer Name <span class="text-danger">*</span></label>
                                        <input type="text" name="manufacturer_name" id="masterManufacturerInput" value="{{ old('manufacturer_name') }}" class="form-control" maxlength="191" required placeholder="e.g. NutriLabs India">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Mfg Date <span class="text-danger">*</span></label>
                                        <input type="date" name="mfg_date" id="masterMfgInput" value="{{ old('mfg_date') }}" max="{{ date('Y-m-d') }}" class="form-control" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Default Expiry Date <span class="text-danger">*</span></label>
                                        <input type="date" name="default_expiry_date" id="masterDefaultExpInput" value="{{ old('default_expiry_date') }}" class="form-control" required>
                                    </div>
                                    <div class="col-12">
                                        <label class="form-label">Batch Notes (Optional)</label>
                                        <input type="text" name="notes" value="{{ old('notes') }}" class="form-control" placeholder="QC lot summary, warehouse rack, etc.">
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div>
                                    <h6 class="mb-0 fw-bold">Products / Variants Manufactured in This Batch</h6>
                                    <small class="text-secondary-light">Expiry Date pre-fills from Default Expiry Date and can be adjusted per item if needed.</small>
                                </div>
                                <button type="button" class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-1" id="addBatchProductRowBtn">
                                    <iconify-icon icon="lucide:plus"></iconify-icon> Add Product / Variant
                                </button>
                            </div>

                            <div class="table-responsive">
                                <table class="table table-bordered align-middle mb-0">
                                    <thead class="bg-light">
                                        <tr>
                                            <th style="min-width: 220px;">Product <span class="text-danger">*</span></th>
                                            <th style="min-width: 220px;">Variant</th>
                                            <th style="width: 140px;">Qty Received <span class="text-danger">*</span></th>
                                            <th style="width: 170px;">Expiry Date <span class="text-danger">*</span></th>
                                            <th style="width: 65px;" class="text-center">Remove</th>
                                        </tr>
                                    </thead>
                                    <tbody id="batchItemsRepeater"></tbody>
                                </table>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary-600">Save Production Batch</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Edit Single SKU Batch Line Modal -->
        <div class="modal fade" id="editBatchModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <form method="POST" id="editBatchForm">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <h5 class="modal-title">Edit SKU Batch Line</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Batch No. <span class="text-danger">*</span></label>
                                    <input type="text" name="batch_no" id="editBatchNo" class="form-control text-uppercase" maxlength="100" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Manufacturer Name <span class="text-danger">*</span></label>
                                    <input type="text" name="manufacturer_name" id="editBatchManufacturer" class="form-control" maxlength="191" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Mfg Date <span class="text-danger">*</span></label>
                                    <input type="date" name="mfg_date" id="editBatchMfg" max="{{ date('Y-m-d') }}" class="form-control" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Expiry Date <span class="text-danger">*</span></label>
                                    <input type="date" name="expiry_date" id="editBatchExpiry" class="form-control" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Quantity Received <span class="text-danger">*</span></label>
                                    <input type="number" name="qty_received" id="editBatchQty" min="0" class="form-control" required>
                                    <small class="text-secondary-light" id="editBatchAllocHint"></small>
                                </div>
                                <div class="col-12">
                                    <div class="form-check form-switch">
                                        <input type="hidden" name="is_active" value="0">
                                        <input class="form-check-input" type="checkbox" name="is_active" value="1" id="editBatchActive">
                                        <label class="form-check-label" for="editBatchActive">SKU Batch Line Active for Sale &amp; Order Allocation</label>
                                    </div>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Notes</label>
                                    <textarea name="notes" id="editBatchNotes" rows="2" class="form-control"></textarea>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary-600">Update Batch Line</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        @php
            $productVariantsMap = $products->mapWithKeys(function ($prod) {
                return [
                    $prod->id => $prod->variants->map(fn ($v) => [
                        'id' => $v->id,
                        'label' => $v->name.($v->sku ? " ({$v->sku})" : ''),
                    ])->values(),
                ];
            });
            $productOptions = $products->map(fn ($p) => ['id' => $p->id, 'name' => $p->name])->values();
        @endphp

        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const variantsMap = @json($productVariantsMap);
                const productList = @json($productOptions);
                const repeater = document.getElementById('batchItemsRepeater');
                const addRowBtn = document.getElementById('addBatchProductRowBtn');
                const defaultExpInput = document.getElementById('masterDefaultExpInput');
                const existingWrap = document.getElementById('existingMasterSelectorWrap');
                const existingSelect = document.getElementById('existingMasterSelect');
                const newHeaderWrap = document.getElementById('newMasterHeaderFields');
                const headerInputs = ['masterBatchNoInput', 'masterManufacturerInput', 'masterMfgInput', 'masterDefaultExpInput'];
                let rowCounter = 0;

                function populateRowVariants(productSelect, variantSelect) {
                    const list = variantsMap[productSelect.value] || [];
                    variantSelect.innerHTML = '';
                    if (list.length === 0) {
                        variantSelect.innerHTML = '<option value="">Default / Simple Product</option>';
                        return;
                    }
                    list.forEach(function (v) {
                        const opt = document.createElement('option');
                        opt.value = v.id;
                        opt.textContent = v.label;
                        variantSelect.appendChild(opt);
                    });
                }

                function currentDefaultExpiry() {
                    const checkedMode = document.querySelector('input[name="batch_mode_toggle"]:checked')?.value || 'new';
                    if (checkedMode === 'existing' && existingSelect && existingSelect.selectedOptions[0]) {
                        return existingSelect.selectedOptions[0].dataset.exp || '';
                    }
                    return defaultExpInput ? defaultExpInput.value : '';
                }

                function appendBatchProductRow(presetProductId = '') {
                    if (!repeater) return;
                    const idx = rowCounter++;
                    const tr = document.createElement('tr');
                    const prodOptionsHtml = ['<option value="">-- Select Product --</option>']
                        .concat(productList.map(p => `<option value="${p.id}" ${String(presetProductId) === String(p.id) ? 'selected' : ''}>${p.name}</option>`))
                        .join('');

                    tr.innerHTML = `
                        <td><select name="items[${idx}][product_id]" class="form-select form-select-sm batch-row-product" required>${prodOptionsHtml}</select></td>
                        <td><select name="items[${idx}][product_variant_id]" class="form-select form-select-sm batch-row-variant"><option value="">Default / Simple Product</option></select></td>
                        <td><input type="number" name="items[${idx}][qty_received]" value="10" min="1" class="form-control form-control-sm" required></td>
                        <td><input type="date" name="items[${idx}][expiry_date]" value="${currentDefaultExpiry()}" class="form-control form-control-sm batch-row-expiry" required></td>
                        <td class="text-center"><button type="button" class="btn btn-sm btn-outline-danger remove-batch-row">×</button></td>
                    `;

                    const pSelect = tr.querySelector('.batch-row-product');
                    const vSelect = tr.querySelector('.batch-row-variant');
                    pSelect.addEventListener('change', function () {
                        populateRowVariants(pSelect, vSelect);
                    });
                    if (presetProductId) {
                        populateRowVariants(pSelect, vSelect);
                    }
                    tr.querySelector('.remove-batch-row').addEventListener('click', function () {
                        if (repeater.children.length > 1) {
                            tr.remove();
                        }
                    });
                    repeater.appendChild(tr);
                }

                document.querySelectorAll('input[name="batch_mode_toggle"]').forEach(function (radio) {
                    radio.addEventListener('change', function () {
                        const isExisting = this.value === 'existing';
                        if (existingWrap) existingWrap.style.display = isExisting ? 'block' : 'none';
                        if (newHeaderWrap) newHeaderWrap.style.display = isExisting ? 'none' : 'flex';
                        if (existingSelect) existingSelect.required = isExisting;
                        if (!isExisting && existingSelect) existingSelect.value = '';
                        headerInputs.forEach(function (id) {
                            const el = document.getElementById(id);
                            if (el) el.required = !isExisting;
                        });
                    });
                });

                if (defaultExpInput) {
                    defaultExpInput.addEventListener('change', function () {
                        document.querySelectorAll('.batch-row-expiry').forEach(function (input) {
                            if (!input.value) input.value = defaultExpInput.value;
                        });
                    });
                }

                if (existingSelect) {
                    existingSelect.addEventListener('change', function () {
                        const exp = this.selectedOptions[0]?.dataset.exp || '';
                        if (exp) {
                            document.querySelectorAll('.batch-row-expiry').forEach(function (input) {
                                if (!input.value) input.value = exp;
                            });
                        }
                    });
                }

                if (addRowBtn) {
                    addRowBtn.addEventListener('click', function () {
                        appendBatchProductRow();
                    });
                }

                appendBatchProductRow("{{ $selectedProductId > 0 ? $selectedProductId : '' }}");

                document.querySelectorAll('.edit-batch-btn').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        document.getElementById('editBatchForm').action = this.dataset.action;
                        document.getElementById('editBatchNo').value = this.dataset.batchNo;
                        document.getElementById('editBatchMfg').value = this.dataset.mfgDate;
                        document.getElementById('editBatchExpiry').value = this.dataset.expiryDate;
                        document.getElementById('editBatchManufacturer').value = this.dataset.manufacturer;
                        const alloc = Number(this.dataset.qtyAllocated || 0);
                        const qtyInput = document.getElementById('editBatchQty');
                        qtyInput.value = this.dataset.qtyReceived;
                        qtyInput.min = alloc;
                        document.getElementById('editBatchAllocHint').textContent = `Already allocated: ${alloc} unit(s)`;
                        document.getElementById('editBatchActive').checked = this.dataset.active === '1';
                        document.getElementById('editBatchNotes').value = this.dataset.notes || '';
                    });
                });
            });
        </script>
    @endcan
@endsection
