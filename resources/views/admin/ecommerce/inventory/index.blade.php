@extends('layouts.admin')
@php
    $title = 'Inventory & Batches';
    $subTitle = 'Ecommerce / Inventory & Batch Control';
@endphp

@section('content')
    @include('admin.partials.messages')

    <div class="row row-cols-xl-4 row-cols-sm-2 row-cols-1 g-3 mb-24">
        <div class="col">
            <div class="card border-0 radius-12 h-100">
                <div class="card-body p-20">
                    <span class="text-secondary-light text-sm fw-medium">Active Valid Batches</span>
                    <h4 class="mb-0 mt-2 fw-bold text-primary-600">{{ number_format($kpis['active_batches']) }}</h4>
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
                    <span class="text-secondary-light text-sm fw-medium">Expiring Within 30 Days</span>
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

    <div class="card border-0 radius-12">
        <div class="card-header bg-base border-bottom py-16 px-24 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h5 class="card-title mb-0">Batch-Wise Inventory &amp; Expiry Control</h5>
                <small class="text-secondary-light">
                    Only active batches with <code>expiry_date &gt; today{{ $minShelfDays > 0 ? ' + '.$minShelfDays.'d' : '' }}</code> are sellable and available for manual order allocation.
                </small>
            </div>
            @can('manage products', 'admin')
                <button type="button" class="btn btn-primary-600 d-inline-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#addBatchModal">
                    <iconify-icon icon="lucide:plus" class="text-lg"></iconify-icon>
                    Add New Batch
                </button>
            @endcan
        </div>

        <div class="card-body p-24">
            <form method="GET" action="{{ route('admin.ecommerce.inventory.index') }}" class="row g-3 mb-24 align-items-end">
                <div class="col-lg-4 col-md-6">
                    <label class="form-label text-sm">Search Batch / Manufacturer / Product / SKU</label>
                    <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="e.g. BATCH-2026-01 or Acme Labs">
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
                        <option value="all" {{ $expiryStatus === 'all' ? 'selected' : '' }}>All Batches</option>
                        <option value="valid" {{ $expiryStatus === 'valid' ? 'selected' : '' }}>Valid (Unexpired)</option>
                        <option value="expiring_soon" {{ $expiryStatus === 'expiring_soon' ? 'selected' : '' }}>Expiring Soon (&lt;= 30 Days)</option>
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
                                $statusKey = $batch->expiryStatus();
                                $daysLeft = $batch->expiry_date
                                    ? \Illuminate\Support\Carbon::today()->diffInDays($batch->expiry_date->copy()->startOfDay(), false)
                                    : null;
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
                                    <a href="{{ route('admin.ecommerce.inventory.batches.show', $batch) }}" class="fw-bold text-primary-600">
                                        {{ $batch->batch_no }}
                                    </a>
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
                                    @if (! $batch->is_active)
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
                                        <a href="{{ route('admin.ecommerce.inventory.batches.show', $batch) }}" class="btn btn-sm btn-outline-info" title="Trace Orders for Batch">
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
                                                <form method="POST" action="{{ route('admin.ecommerce.inventory.batches.destroy', $batch) }}" class="d-inline" onsubmit="return confirm('Delete unused batch {{ $batch->batch_no }}?')">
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
                                    No batches found matching your filters. Add your first product batch to enable batch-wise inventory &amp; expiry control.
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
        <!-- Add Batch Modal -->
        <div class="modal fade" id="addBatchModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <form method="POST" action="{{ route('admin.ecommerce.inventory.batches.store') }}">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title">Add Product Inventory Batch</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label">Product <span class="text-danger">*</span></label>
                                    <select name="product_id" id="batchProductSelect" class="form-select" required>
                                        <option value="">-- Select Product --</option>
                                        @foreach ($products as $prod)
                                            <option value="{{ $prod->id }}" {{ (int) old('product_id') === $prod->id ? 'selected' : '' }}>
                                                {{ $prod->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Variant</label>
                                    <select name="product_variant_id" id="batchVariantSelect" class="form-select">
                                        <option value="">Default / Simple Product</option>
                                    </select>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Batch No. <span class="text-danger">*</span></label>
                                    <input type="text" name="batch_no" value="{{ old('batch_no') }}" class="form-control text-uppercase" maxlength="100" required placeholder="e.g. NB-2026-B01">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Manufacturer Name <span class="text-danger">*</span></label>
                                    <input type="text" name="manufacturer_name" value="{{ old('manufacturer_name') }}" class="form-control" maxlength="191" required placeholder="e.g. NutriLabs Pvt. Ltd.">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Mfg Date <span class="text-danger">*</span></label>
                                    <input type="date" name="mfg_date" value="{{ old('mfg_date') }}" max="{{ date('Y-m-d') }}" class="form-control" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Expiry Date <span class="text-danger">*</span></label>
                                    <input type="date" name="expiry_date" value="{{ old('expiry_date') }}" class="form-control" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Quantity Received <span class="text-danger">*</span></label>
                                    <input type="number" name="qty_received" value="{{ old('qty_received', 10) }}" min="1" class="form-control" required>
                                </div>
                                <div class="col-12">
                                    <label class="form-label">Notes (Optional)</label>
                                    <textarea name="notes" rows="2" class="form-control" placeholder="QC remarks, warehouse shelf location, etc.">{{ old('notes') }}</textarea>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary-600">Save Batch</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Edit Batch Modal -->
        <div class="modal fade" id="editBatchModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg">
                <div class="modal-content">
                    <form method="POST" id="editBatchForm">
                        @csrf
                        @method('PUT')
                        <div class="modal-header">
                            <h5 class="modal-title">Edit Batch Details</h5>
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
                                        <label class="form-check-label" for="editBatchActive">Batch Active for Sale &amp; Order Allocation</label>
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
                            <button type="submit" class="btn btn-primary-600">Update Batch</button>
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
        @endphp

        <script>
            document.addEventListener('DOMContentLoaded', function () {
                const variantsMap = @json($productVariantsMap);
                const prodSelect = document.getElementById('batchProductSelect');
                const varSelect = document.getElementById('batchVariantSelect');

                function populateVariants(productId, selectedVariantId = '') {
                    if (!varSelect) return;
                    const list = variantsMap[productId] || [];
                    varSelect.innerHTML = '';
                    if (list.length === 0) {
                        varSelect.innerHTML = '<option value="">Default / Simple Product</option>';
                        return;
                    }
                    list.forEach(function (item) {
                        const opt = document.createElement('option');
                        opt.value = item.id;
                        opt.textContent = item.label;
                        if (String(selectedVariantId) === String(item.id)) {
                            opt.selected = true;
                        }
                        varSelect.appendChild(opt);
                    });
                }

                if (prodSelect) {
                    prodSelect.addEventListener('change', function () {
                        populateVariants(this.value);
                    });
                    if (prodSelect.value) {
                        populateVariants(prodSelect.value, "{{ old('product_variant_id') }}");
                    }
                }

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
