@extends('layouts.admin')
@php
    $title = 'Production Batch · '.$master->batch_no;
    $subTitle = 'Ecommerce / Inventory / Master Batch #'.$master->batch_no;
    $statusKey = $master->expiryStatus();
@endphp

@section('content')
    @include('admin.partials.messages')

    <div class="mb-16 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <a href="{{ route('admin.ecommerce.inventory.index') }}" class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1">
            <iconify-icon icon="lucide:arrow-left"></iconify-icon> Back to Inventory &amp; Batches
        </a>

        @can('manage products', 'admin')
            <div class="d-flex gap-2">
                <form method="POST" action="{{ route('admin.ecommerce.inventory.masters.toggle', $master) }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="btn btn-sm {{ $master->is_active ? 'btn-warning' : 'btn-success' }}">
                        {{ $master->is_active ? 'Quarantine Entire Batch (Recall)' : 'Reactivate Entire Batch' }}
                    </button>
                </form>
                <form method="POST" action="{{ route('admin.ecommerce.inventory.masters.destroy', $master) }}" onsubmit="return confirm('Delete production batch {{ $master->batch_no }}? Allowed only if no order allocations exist.')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-sm btn-outline-danger">Delete Master Batch</button>
                </form>
            </div>
        @endcan
    </div>

    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24 d-flex justify-content-between align-items-center">
            <div>
                <h5 class="card-title mb-0">Production Batch Master: <code>{{ $master->batch_no }}</code></h5>
                <small class="text-secondary-light">{{ $master->items->count() }} product SKU(s) produced in this batch</small>
            </div>
            @if (! $master->is_active)
                <span class="badge bg-neutral-200 text-dark">Master Quarantined</span>
            @elseif ($statusKey === 'expired')
                <span class="badge bg-danger-focus text-danger-main">Expired</span>
            @elseif ($statusKey === 'expiring_soon')
                <span class="badge bg-warning-focus text-warning-main">Expiring Soon</span>
            @else
                <span class="badge bg-success-focus text-success-main">Active</span>
            @endif
        </div>
        <div class="card-body p-24">
            <div class="row g-3 mb-20">
                <div class="col-md-3">
                    <span class="text-secondary-light text-sm d-block">Manufacturer Name</span>
                    <strong>{{ $master->manufacturer_name }}</strong>
                </div>
                <div class="col-md-3">
                    <span class="text-secondary-light text-sm d-block">Manufacturing Date</span>
                    <strong>{{ $master->mfg_date?->format('d M Y') }}</strong>
                </div>
                <div class="col-md-3">
                    <span class="text-secondary-light text-sm d-block">Default Expiry Date</span>
                    <strong>{{ $master->default_expiry_date?->format('d M Y') }}</strong>
                </div>
                <div class="col-md-3">
                    <span class="text-secondary-light text-sm d-block">Total Units (Avail / Alloc / Recv)</span>
                    <strong>
                        {{ number_format($master->items->sum('qty_available')) }} /
                        {{ number_format($master->items->sum('qty_allocated')) }} /
                        {{ number_format($master->items->sum('qty_received')) }}
                    </strong>
                </div>
            </div>

            @can('manage products', 'admin')
                <form method="POST" action="{{ route('admin.ecommerce.inventory.masters.update', $master) }}" class="border-top pt-3">
                    @csrf
                    @method('PUT')
                    <div class="row g-3 align-items-end">
                        <div class="col-md-3">
                            <label class="form-label text-sm">Batch No.</label>
                            <input type="text" name="batch_no" value="{{ old('batch_no', $master->batch_no) }}" class="form-control form-control-sm text-uppercase" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label text-sm">Manufacturer</label>
                            <input type="text" name="manufacturer_name" value="{{ old('manufacturer_name', $master->manufacturer_name) }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label text-sm">Mfg Date</label>
                            <input type="date" name="mfg_date" value="{{ old('mfg_date', $master->mfg_date?->format('Y-m-d')) }}" max="{{ date('Y-m-d') }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label text-sm">Default Expiry</label>
                            <input type="date" name="default_expiry_date" value="{{ old('default_expiry_date', $master->default_expiry_date?->format('Y-m-d')) }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" class="btn btn-sm btn-outline-primary w-100">Update Header</button>
                        </div>
                    </div>
                </form>
            @endcan
        </div>
    </div>

    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24 d-flex justify-content-between align-items-center">
            <h5 class="card-title mb-0">Products &amp; Variants Manufactured in {{ $master->batch_no }}</h5>
        </div>
        <div class="card-body p-24">
            <div class="table-responsive mb-24">
                <table class="table bordered-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Variant</th>
                            <th>Expiry Date</th>
                            <th>Status</th>
                            <th>Qty (Avail / Alloc / Recv)</th>
                            <th class="text-end">Trace</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($master->items as $itemLine)
                            <tr>
                                <td class="fw-semibold">{{ $itemLine->product?->name ?? 'Deleted Product' }}</td>
                                <td>{{ $itemLine->productVariant?->name ?? 'Default Unit' }}</td>
                                <td>{{ $itemLine->expiry_date?->format('d M Y') }}</td>
                                <td>
                                    <span class="badge {{ $itemLine->isEffectivelyActive() && ! $itemLine->isExpired() ? 'bg-success-focus text-success-main' : 'bg-danger-focus text-danger-main' }}">
                                        {{ ! $itemLine->isEffectivelyActive() ? 'Quarantined' : ($itemLine->isExpired() ? 'Expired' : 'Active') }}
                                    </span>
                                </td>
                                <td><strong>{{ $itemLine->qty_available }}</strong> / {{ $itemLine->qty_allocated }} / {{ $itemLine->qty_received }}</td>
                                <td class="text-end">
                                    <a href="{{ route('admin.ecommerce.inventory.batches.show', $itemLine) }}" class="btn btn-sm btn-outline-info">SKU Orders</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @can('manage products', 'admin')
                <div class="p-3 rounded border bg-light">
                    <h6 class="fw-bold mb-2">Add Another Product / Variant to Batch {{ $master->batch_no }}</h6>
                    <form method="POST" action="{{ route('admin.ecommerce.inventory.masters.store') }}" class="row g-3 align-items-end">
                        @csrf
                        <input type="hidden" name="existing_batch_id" value="{{ $master->id }}">
                        <div class="col-md-4">
                            <label class="form-label text-sm">Product</label>
                            <select name="items[0][product_id]" id="appendProductSelect" class="form-select form-select-sm" required>
                                <option value="">-- Select Product --</option>
                                @foreach ($products as $prod)
                                    <option value="{{ $prod->id }}">{{ $prod->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label text-sm">Variant</label>
                            <select name="items[0][product_variant_id]" id="appendVariantSelect" class="form-select form-select-sm">
                                <option value="">Default / Simple Product</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label text-sm">Qty Received</label>
                            <input type="number" name="items[0][qty_received]" value="10" min="1" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label text-sm">Expiry Date</label>
                            <input type="date" name="items[0][expiry_date]" value="{{ $master->default_expiry_date?->format('Y-m-d') }}" class="form-control form-control-sm" required>
                        </div>
                        <div class="col-md-1">
                            <button type="submit" class="btn btn-sm btn-primary-600 w-100">Add</button>
                        </div>
                    </form>
                </div>

                @php
                    $appendVariantsMap = $products->mapWithKeys(fn ($prod) => [
                        $prod->id => $prod->variants->map(fn ($v) => [
                            'id' => $v->id,
                            'label' => $v->name.($v->sku ? " ({$v->sku})" : ''),
                        ])->values(),
                    ]);
                @endphp
                <script>
                    document.addEventListener('DOMContentLoaded', function () {
                        const vMap = @json($appendVariantsMap);
                        const pSel = document.getElementById('appendProductSelect');
                        const vSel = document.getElementById('appendVariantSelect');
                        if (pSel && vSel) {
                            pSel.addEventListener('change', function () {
                                const list = vMap[this.value] || [];
                                vSel.innerHTML = '';
                                if (list.length === 0) {
                                    vSel.innerHTML = '<option value="">Default / Simple Product</option>';
                                    return;
                                }
                                list.forEach(function (v) {
                                    const opt = document.createElement('option');
                                    opt.value = v.id;
                                    opt.textContent = v.label;
                                    vSel.appendChild(opt);
                                });
                            });
                        }
                    });
                </script>
            @endcan
        </div>
    </div>

    <div class="card border-0 radius-12">
        <div class="card-header bg-base border-bottom py-16 px-24">
            <h5 class="card-title mb-0">All Orders &amp; Customers Using Batch {{ $master->batch_no }}</h5>
        </div>
        <div class="card-body p-24">
            <div class="table-responsive">
                <table class="table bordered-table mb-0 align-middle">
                    <thead>
                        <tr>
                            <th>Order #</th>
                            <th>Customer</th>
                            <th>Product / Item</th>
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
                                <td colspan="7" class="text-center py-4 text-secondary-light">No orders have been fulfilled from this batch yet.</td>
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
