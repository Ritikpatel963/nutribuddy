@extends('layouts.admin')
@php
    $title = 'Inventory & Batches';
    $subTitle = 'Ecommerce / Product Stock Summary, Batch Lots & Expiry Control';
@endphp

@push('styles')
<style>
    .inv-kpi-card {
        border: 1px solid rgba(15, 23, 42, .06);
        border-radius: 14px;
        transition: transform .15s ease, box-shadow .15s ease;
    }
    .inv-kpi-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(15, 23, 42, .05);
    }
    .inv-kpi-icon {
        width: 40px;
        height: 40px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
    }
    .inv-workspace-card {
        border: 1px solid rgba(15, 23, 42, .07);
        border-radius: 16px;
        box-shadow: 0 4px 18px rgba(15, 23, 42, .03);
    }
    .inv-nav-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: .5rem;
        border-bottom: 1px solid #edf0f4;
        padding: .85rem 1.5rem 0;
        background: #fafbfc;
        border-radius: 16px 16px 0 0;
    }
    .inv-nav-tab {
        display: inline-flex;
        align-items: center;
        gap: .45rem;
        padding: .65rem 1rem;
        font-size: .875rem;
        font-weight: 600;
        color: #64748b;
        border-bottom: 2px solid transparent;
        text-decoration: none;
        transition: color .15s ease, border-color .15s ease;
    }
    .inv-nav-tab:hover {
        color: #0f172a;
    }
    .inv-nav-tab.is-active {
        color: #2f5d3a;
        border-bottom-color: #2f5d3a;
        background: #fff;
        border-radius: 10px 10px 0 0;
    }
    .inv-count-pill {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 22px;
        height: 20px;
        padding: 0 6px;
        border-radius: 999px;
        font-size: .72rem;
        font-weight: 700;
        background: #eef2f6;
        color: #334155;
    }
    .inv-nav-tab.is-active .inv-count-pill {
        background: #e7f4eb;
        color: #1f512e;
    }
    .inv-status-pills {
        display: flex;
        flex-wrap: wrap;
        gap: .45rem;
    }
    .inv-status-pill {
        display: inline-flex;
        align-items: center;
        gap: .35rem;
        padding: .35rem .75rem;
        border-radius: 999px;
        font-size: .78rem;
        font-weight: 600;
        border: 1px solid #e2e8f0;
        color: #475569;
        background: #fff;
        text-decoration: none;
        transition: all .15s ease;
    }
    .inv-status-pill:hover {
        border-color: #cbd5e1;
        background: #f8fafc;
        color: #0f172a;
    }
    .inv-status-pill.is-active {
        background: #2f5d3a;
        border-color: #2f5d3a;
        color: #fff;
    }
    .inv-stock-bar {
        height: 7px;
        width: 100%;
        min-width: 110px;
        max-width: 170px;
        background: #f1f5f9;
        border-radius: 999px;
        overflow: hidden;
        display: flex;
        margin-top: 5px;
    }
    .inv-stock-bar-avail { background: #16a34a; }
    .inv-stock-bar-alloc { background: #2563eb; }
    .inv-stock-bar-expired { background: #dc2626; }
    .inv-table th {
        font-size: .75rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: .04em;
        color: #64748b;
        background: #f8fafc;
        white-space: nowrap;
    }
    .inv-table td {
        vertical-align: middle;
        font-size: .875rem;
    }
</style>
@endpush

@section('content')

    <div class="row row-cols-xl-5 row-cols-sm-2 row-cols-1 g-3 mb-24">
        <div class="col">
            <div class="card inv-kpi-card h-100">
                <div class="card-body p-20 d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <span class="text-secondary-light text-xs fw-semibold text-uppercase">Sellable Units</span>
                        <h4 class="mb-0 mt-1 fw-bold text-success-main">{{ number_format($kpis['sellable_units']) }}</h4>
                        <small class="text-secondary-light">{{ number_format($kpis['sku_count']) }} active SKUs tracked</small>
                    </div>
                    <span class="inv-kpi-icon bg-success-focus text-success-main"><iconify-icon icon="lucide:package-check"></iconify-icon></span>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card inv-kpi-card h-100">
                <div class="card-body p-20 d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <span class="text-secondary-light text-xs fw-semibold text-uppercase">Production Batches</span>
                        <h4 class="mb-0 mt-1 fw-bold text-primary-600">{{ number_format($kpis['master_batches']) }}</h4>
                        <small class="text-secondary-light">Active manufacturing lots</small>
                    </div>
                    <span class="inv-kpi-icon bg-primary-50 text-primary-600"><iconify-icon icon="lucide:layers"></iconify-icon></span>
                </div>
            </div>
        </div>
        <div class="col">
            <div class="card inv-kpi-card h-100">
                <div class="card-body p-20 d-flex justify-content-between align-items-start gap-2">
                    <div>
                        <span class="text-secondary-light text-xs fw-semibold text-uppercase">Active SKU Lines</span>
                        <h4 class="mb-0 mt-1 fw-bold text-info-main">{{ number_format($kpis['active_batches']) }}</h4>
                        <small class="text-secondary-light">In-stock unexpired lines</small>
                    </div>
                    <span class="inv-kpi-icon bg-info-focus text-info-main"><iconify-icon icon="lucide:boxes"></iconify-icon></span>
                </div>
            </div>
        </div>
        <div class="col">
            <a href="{{ route('admin.ecommerce.inventory.index', ['tab' => 'sku', 'expiry_status' => 'expiring_soon']) }}" class="text-decoration-none">
                <div class="card inv-kpi-card h-100">
                    <div class="card-body p-20 d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <span class="text-secondary-light text-xs fw-semibold text-uppercase">Expiring Soon</span>
                            <h4 class="mb-0 mt-1 fw-bold text-warning-main">{{ number_format($kpis['expiring_soon']) }}</h4>
                            <small class="text-secondary-light">Within alert window</small>
                        </div>
                        <span class="inv-kpi-icon bg-warning-focus text-warning-main"><iconify-icon icon="lucide:clock-alert"></iconify-icon></span>
                    </div>
                </div>
            </a>
        </div>
        <div class="col">
            <a href="{{ route('admin.ecommerce.inventory.index', ['tab' => 'sku', 'expiry_status' => 'expired']) }}" class="text-decoration-none">
                <div class="card inv-kpi-card h-100">
                    <div class="card-body p-20 d-flex justify-content-between align-items-start gap-2">
                        <div>
                            <span class="text-secondary-light text-xs fw-semibold text-uppercase">Expired Blocked</span>
                            <h4 class="mb-0 mt-1 fw-bold text-danger-main">{{ number_format($kpis['expired_units']) }}</h4>
                            <small class="text-secondary-light">Blocked from dispatch</small>
                        </div>
                        <span class="inv-kpi-icon bg-danger-focus text-danger-main"><iconify-icon icon="lucide:shield-alert"></iconify-icon></span>
                    </div>
                </div>
            </a>
        </div>
    </div>

    <div class="card inv-workspace-card">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 px-24 pt-16 pb-12 border-bottom bg-base" style="border-radius: 16px 16px 0 0;">
            <div>
                <h5 class="card-title mb-0">Warehouse Inventory &amp; Batch Control</h5>
                <small class="text-secondary-light">
                    Sellable stock is computed from active unexpired batch lines
                    (<code>expiry_date &gt; today{{ $minShelfDays > 0 ? ' + '.$minShelfDays.'d' : '' }}</code>).
                </small>
            </div>
            @can('manage products', 'admin')
                <button type="button" class="btn btn-primary-600 d-inline-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#createMasterBatchModal">
                    <iconify-icon icon="lucide:plus-circle" class="text-lg"></iconify-icon>
                    Create / Append Production Batch
                </button>
            @endcan
        </div>

        <nav class="inv-nav-tabs" aria-label="Inventory workspace sections">
            <a href="{{ route('admin.ecommerce.inventory.index', array_filter(['tab' => 'products', 'search' => $search ?: null, 'product_id' => $selectedProductId ?: null])) }}"
               class="inv-nav-tab {{ $activeTab === 'products' ? 'is-active' : '' }}">
                <iconify-icon icon="lucide:package"></iconify-icon>
                Stock by Product / SKU
                <span class="inv-count-pill">{{ number_format($kpis['sku_count']) }}</span>
            </a>
            <a href="{{ route('admin.ecommerce.inventory.index', array_filter(['tab' => 'sku', 'search' => $search ?: null, 'product_id' => $selectedProductId ?: null, 'expiry_status' => $expiryStatus !== 'all' ? $expiryStatus : null])) }}"
               class="inv-nav-tab {{ $activeTab === 'sku' ? 'is-active' : '' }}">
                <iconify-icon icon="lucide:barcode"></iconify-icon>
                SKU Batch Lines
                <span class="inv-count-pill">{{ number_format($statusCounts['all']) }}</span>
            </a>
            <a href="{{ route('admin.ecommerce.inventory.index', array_filter(['tab' => 'masters', 'search' => $search ?: null, 'product_id' => $selectedProductId ?: null])) }}"
               class="inv-nav-tab {{ $activeTab === 'masters' ? 'is-active' : '' }}">
                <iconify-icon icon="lucide:layers"></iconify-icon>
                Production Batch Runs
                <span class="inv-count-pill">{{ number_format($kpis['master_batches']) }}</span>
            </a>
        </nav>

        <div class="card-body p-24">
            <form method="GET" action="{{ route('admin.ecommerce.inventory.index') }}" class="row g-3 mb-16 align-items-end">
                <input type="hidden" name="tab" value="{{ $activeTab }}">
                <div class="{{ $activeTab === 'sku' ? 'col-lg-4' : 'col-lg-5' }} col-md-6">
                    <label class="form-label text-xs fw-semibold text-uppercase text-secondary-light">
                        Search {{ $activeTab === 'products' ? 'Product / Variant / SKU' : 'Batch No. / Manufacturer / Product / SKU' }}
                    </label>
                    <input type="text" name="search" value="{{ $search }}" class="form-control" placeholder="{{ $activeTab === 'products' ? 'Product name or SKU...' : 'e.g. NB-2026-01 or NutriLabs' }}">
                </div>
                <div class="col-lg-3 col-md-6">
                    <label class="form-label text-xs fw-semibold text-uppercase text-secondary-light">Product</label>
                    <select name="product_id" class="form-select">
                        <option value="0">All Individual Products</option>
                        @foreach ($products as $prod)
                            <option value="{{ $prod->id }}" {{ $selectedProductId === $prod->id ? 'selected' : '' }}>
                                {{ $prod->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                @if ($activeTab === 'sku')
                    <div class="col-lg-3 col-md-6">
                        <label class="form-label text-xs fw-semibold text-uppercase text-secondary-light">Expiry / Status</label>
                        <select name="expiry_status" class="form-select">
                            <option value="all" {{ $expiryStatus === 'all' ? 'selected' : '' }}>All Batch Lines ({{ $statusCounts['all'] }})</option>
                            <option value="valid" {{ $expiryStatus === 'valid' ? 'selected' : '' }}>Valid ({{ $statusCounts['valid'] }})</option>
                            <option value="expiring_soon" {{ $expiryStatus === 'expiring_soon' ? 'selected' : '' }}>Expiring Soon ({{ $statusCounts['expiring_soon'] }})</option>
                            <option value="expired" {{ $expiryStatus === 'expired' ? 'selected' : '' }}>Expired ({{ $statusCounts['expired'] }})</option>
                            <option value="quarantined" {{ $expiryStatus === 'quarantined' ? 'selected' : '' }}>Quarantined ({{ $statusCounts['quarantined'] }})</option>
                        </select>
                    </div>
                @endif
                <div class="col-lg-2 col-md-6 d-flex gap-2">
                    <button type="submit" class="btn btn-primary-600 w-100">Filter</button>
                    <a href="{{ route('admin.ecommerce.inventory.index', ['tab' => $activeTab]) }}" class="btn btn-outline-secondary">Reset</a>
                </div>
            </form>

            @if ($activeTab === 'sku')
                <div class="inv-status-pills mb-20">
                    @foreach ([
                        'all' => ['label' => 'All', 'count' => $statusCounts['all']],
                        'valid' => ['label' => 'Valid', 'count' => $statusCounts['valid']],
                        'expiring_soon' => ['label' => 'Expiring Soon', 'count' => $statusCounts['expiring_soon']],
                        'expired' => ['label' => 'Expired Blocked', 'count' => $statusCounts['expired']],
                        'quarantined' => ['label' => 'Quarantined', 'count' => $statusCounts['quarantined']],
                    ] as $statusKey => $meta)
                        <a href="{{ route('admin.ecommerce.inventory.index', array_filter(['tab' => 'sku', 'expiry_status' => $statusKey, 'search' => $search ?: null, 'product_id' => $selectedProductId ?: null])) }}"
                           class="inv-status-pill {{ $expiryStatus === $statusKey ? 'is-active' : '' }}">
                            <span>{{ $meta['label'] }}</span>
                            <span class="opacity-75">({{ number_format($meta['count']) }})</span>
                        </a>
                    @endforeach
                </div>
            @endif

            @if ($activeTab === 'products')
                <div class="table-responsive">
                    <table class="table inv-table bordered-table mb-0 align-middle">
                        <thead>
                            <tr>
                                <th>Product &amp; Variant</th>
                                <th>SKU</th>
                                <th>Sellable Stock</th>
                                <th>Batch Health (Avail / Alloc / Recv)</th>
                                <th>Earliest Valid Expiry</th>
                                <th>Tracking</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($productStocks as $inv)
                                @php
                                    $statKey = ((int) $inv->product_id).':'.($inv->product_variant_id ? (int) $inv->product_variant_id : 'base');
                                    $bStat = $skuBatchStats->get($statKey);
                                    $availQty = $bStat ? (int) $bStat->valid_available_qty : (int) $inv->stock_qty;
                                    $allocQty = (int) ($bStat->total_allocated_qty ?? 0);
                                    $recvQty = (int) ($bStat->total_received_qty ?? 0);
                                    $expiredQty = (int) ($bStat->expired_units ?? 0);
                                    $denom = max(1, $recvQty, $availQty + $allocQty + $expiredQty);
                                    $availPct = min(100, round(($availQty / $denom) * 100));
                                    $allocPct = min(100 - $availPct, round(($allocQty / $denom) * 100));
                                    $expPct = min(100 - $availPct - $allocPct, round(($expiredQty / $denom) * 100));
                                    $earliestExpiry = $bStat?->earliest_valid_expiry ? \Illuminate\Support\Carbon::parse($bStat->earliest_valid_expiry) : null;
                                    $alertWindow = $inv->product?->effectiveExpiryAlertDays() ?? 30;
                                    $daysRemaining = $earliestExpiry ? \Illuminate\Support\Carbon::today()->diffInDays($earliestExpiry->copy()->startOfDay(), false) : null;
                                @endphp
                                <tr>
                                    <td>
                                        <div class="fw-semibold text-dark">{{ $inv->product?->name ?? 'Deleted Product' }}</div>
                                        <small class="text-secondary-light">
                                            {{ $inv->productVariant?->name ?? 'Standard / Default Unit' }}
                                            @if ($bStat)
                                                · {{ (int) $bStat->batch_count }} batch {{ (int) $bStat->batch_count === 1 ? 'line' : 'lines' }}
                                            @endif
                                        </small>
                                    </td>
                                    <td><code>{{ $inv->productVariant?->sku ?? $inv->product?->sku ?? '—' }}</code></td>
                                    <td>
                                        <span class="badge {{ $inv->stock_qty > 0 ? ($inv->stock_qty <= 5 ? 'bg-warning-focus text-warning-main' : 'bg-success-focus text-success-main') : 'bg-danger-focus text-danger-main' }} fs-6 px-12 py-4">
                                            {{ number_format((int) $inv->stock_qty) }} units
                                        </span>
                                        @if ($expiredQty > 0)
                                            <div><small class="text-danger-main fw-medium">{{ number_format($expiredQty) }} expired blocked</small></div>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($recvQty > 0)
                                            <div class="text-sm">
                                                <strong>{{ number_format($availQty) }}</strong>
                                                <span class="text-secondary-light">/ {{ number_format($allocQty) }} alloc / {{ number_format($recvQty) }} recv</span>
                                            </div>
                                            <div class="inv-stock-bar" title="{{ $availQty }} available, {{ $allocQty }} allocated, {{ $expiredQty }} expired">
                                                <div class="inv-stock-bar-avail" style="width: {{ $availPct }}%;"></div>
                                                <div class="inv-stock-bar-alloc" style="width: {{ $allocPct }}%;"></div>
                                                <div class="inv-stock-bar-expired" style="width: {{ $expPct }}%;"></div>
                                            </div>
                                        @else
                                            <span class="text-secondary-light text-sm">Non-batch / manual stock</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($earliestExpiry)
                                            <span class="fw-medium {{ $daysRemaining !== null && $daysRemaining <= $alertWindow ? 'text-warning-main fw-bold' : 'text-dark' }}">
                                                {{ $earliestExpiry->format('d M Y') }}
                                            </span>
                                            @if ($daysRemaining !== null)
                                                <div><small class="text-secondary-light">{{ $daysRemaining }}d left</small></div>
                                            @endif
                                        @else
                                            <span class="text-secondary-light">—</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="badge {{ $inv->track_stock ? 'bg-info-focus text-info-main' : 'bg-neutral-200 text-dark' }}">
                                            {{ $inv->track_stock ? 'Tracked' : 'Unlimited' }}
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1 align-items-center">
                                            <a href="{{ route('admin.ecommerce.inventory.index', ['tab' => 'sku', 'product_id' => $inv->product_id]) }}"
                                               class="btn btn-sm btn-outline-primary">
                                                View Batches
                                            </a>
                                            @can('manage products', 'admin')
                                                <button type="button"
                                                    class="btn btn-sm btn-outline-success quick-add-batch-btn"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#createMasterBatchModal"
                                                    data-product-id="{{ $inv->product_id }}"
                                                    data-variant-id="{{ $inv->product_variant_id ?? '' }}">
                                                    + Add Stock
                                                </button>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center py-5 text-secondary-light">
                                        No matching SKUs found. Adjust filters or inward a production batch above.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-20">{{ $productStocks->links() }}</div>

            @elseif ($activeTab === 'masters')
                <div class="table-responsive">
                    <table class="table inv-table bordered-table mb-0 align-middle">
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
                                    $avail = (int) ($master->total_available_qty ?? 0);
                                    $alloc = (int) ($master->total_allocated_qty ?? 0);
                                    $recv = max(1, (int) ($master->total_received_qty ?? 0));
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
                                            @foreach ($master->items->take(3) as $line)
                                                <span class="badge bg-light text-dark border text-xs">
                                                    {{ $line->product?->name ?? 'Product' }}{{ $line->productVariant ? ' ('.$line->productVariant->name.')' : '' }}: {{ $line->qty_available }}/{{ $line->qty_received }}
                                                </span>
                                            @endforeach
                                            @if ($master->items_count > 3)
                                                <span class="badge bg-info-focus text-info-main text-xs">+{{ $master->items_count - 3 }} more</span>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        <strong>{{ number_format($avail) }}</strong>
                                        <span class="text-secondary-light text-sm">
                                            / {{ number_format($alloc) }} alloc / {{ number_format((int) ($master->total_received_qty ?? 0)) }} recv
                                        </span>
                                        <div class="inv-stock-bar">
                                            <div class="inv-stock-bar-avail" style="width: {{ min(100, round(($avail / $recv) * 100)) }}%;"></div>
                                            <div class="inv-stock-bar-alloc" style="width: {{ min(100, round(($alloc / $recv) * 100)) }}%;"></div>
                                        </div>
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
                                        <div class="d-inline-flex gap-1 align-items-center">
                                            <a href="{{ route('admin.ecommerce.inventory.masters.show', $master) }}" class="btn btn-sm btn-outline-primary">
                                                Manage &amp; Trace
                                            </a>
                                            @can('manage products', 'admin')
                                                <form method="POST" action="{{ route('admin.ecommerce.inventory.masters.toggle', $master) }}" class="d-inline">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="btn btn-sm {{ $master->is_active ? 'btn-outline-warning' : 'btn-outline-success' }}">
                                                        {{ $master->is_active ? 'Quarantine' : 'Activate' }}
                                                    </button>
                                                </form>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="text-center py-5 text-secondary-light">
                                        No manufacturing batches created yet. Click <strong>Create / Append Production Batch</strong> to inward batch stock.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-20">{{ $masterBatches->links() }}</div>

            @else
                <div class="table-responsive">
                    <table class="table inv-table bordered-table mb-0 align-middle">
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
                                    $recv = max(1, (int) $batch->qty_received);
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
                                        <div class="text-xs text-secondary-light">Mfg: <strong>{{ $batch->mfg_date?->format('d M Y') }}</strong></div>
                                        <div class="text-sm {{ $statusKey === 'expired' || ($daysLeft !== null && $daysLeft <= 7) ? 'text-danger-main fw-bold' : ($statusKey === 'expiring_soon' ? 'text-warning-main fw-semibold' : 'text-dark') }}">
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
                                        <div>
                                            <span class="fw-bold text-dark">{{ number_format($batch->qty_available) }}</span>
                                            <span class="text-secondary-light text-sm">
                                                / {{ number_format($batch->qty_allocated) }} alloc / {{ number_format($batch->qty_received) }} total
                                            </span>
                                        </div>
                                        <div class="inv-stock-bar">
                                            <div class="{{ $statusKey === 'expired' ? 'inv-stock-bar-expired' : 'inv-stock-bar-avail' }}" style="width: {{ min(100, round(($batch->qty_available / $recv) * 100)) }}%;"></div>
                                            <div class="inv-stock-bar-alloc" style="width: {{ min(100, round(($batch->qty_allocated / $recv) * 100)) }}%;"></div>
                                        </div>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1 align-items-center">
                                            <a href="{{ route('admin.ecommerce.inventory.batches.show', $batch) }}" class="btn btn-sm btn-outline-info">
                                                Trace
                                            </a>
                                            @can('manage products', 'admin')
                                                <div class="dropdown">
                                                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                                        Actions
                                                    </button>
                                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                                        <li>
                                                            <button type="button"
                                                                class="dropdown-item edit-batch-btn"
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
                                                                <iconify-icon icon="lucide:edit-2" class="me-1"></iconify-icon> Edit Batch Line
                                                            </button>
                                                        </li>
                                                        @if ($batch->manufacturingBatch)
                                                            <li>
                                                                <a class="dropdown-item" href="{{ route('admin.ecommerce.inventory.masters.show', $batch->manufacturingBatch) }}">
                                                                    <iconify-icon icon="lucide:layers" class="me-1"></iconify-icon> View Production Lot
                                                                </a>
                                                            </li>
                                                        @endif
                                                        <li>
                                                            <form method="POST" action="{{ route('admin.ecommerce.inventory.batches.toggle', $batch) }}">
                                                                @csrf
                                                                @method('PATCH')
                                                                <button type="submit" class="dropdown-item {{ $batch->is_active ? 'text-warning' : 'text-success' }}">
                                                                    <iconify-icon icon="{{ $batch->is_active ? 'lucide:shield-off' : 'lucide:shield-check' }}" class="me-1"></iconify-icon>
                                                                    {{ $batch->is_active ? 'Quarantine Line' : 'Activate Line' }}
                                                                </button>
                                                            </form>
                                                        </li>
                                                        @if ($batch->qty_allocated === 0 && ! $batch->allocations()->exists())
                                                            <li><hr class="dropdown-divider"></li>
                                                            <li>
                                                                <form method="POST" action="{{ route('admin.ecommerce.inventory.batches.destroy', $batch) }}" onsubmit="return confirm('Delete unused batch line {{ $batch->batch_no }}?')">
                                                                    @csrf
                                                                    @method('DELETE')
                                                                    <button type="submit" class="dropdown-item text-danger">
                                                                        <iconify-icon icon="lucide:trash-2" class="me-1"></iconify-icon> Delete Line
                                                                    </button>
                                                                </form>
                                                            </li>
                                                        @endif
                                                    </ul>
                                                </div>
                                            @endcan
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center py-5 text-secondary-light">
                                        No batch items found matching your filters.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-20">{{ $batches->links() }}</div>
            @endif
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

                function populateRowVariants(productSelect, variantSelect, presetVariantId = '') {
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
                        if (presetVariantId && String(v.id) === String(presetVariantId)) {
                            opt.selected = true;
                        }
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

                function appendBatchProductRow(presetProductId = '', presetVariantId = '') {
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
                        populateRowVariants(pSelect, vSelect, presetVariantId);
                    }
                    tr.querySelector('.remove-batch-row').addEventListener('click', function () {
                        if (repeater.children.length > 1) {
                            tr.remove();
                        }
                    });
                    repeater.appendChild(tr);
                }

                document.querySelectorAll('.quick-add-batch-btn').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        if (!repeater) return;
                        repeater.innerHTML = '';
                        appendBatchProductRow(this.dataset.productId || '', this.dataset.variantId || '');
                    });
                });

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
