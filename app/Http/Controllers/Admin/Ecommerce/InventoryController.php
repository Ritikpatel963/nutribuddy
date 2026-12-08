<?php

namespace App\Http\Controllers\Admin\Ecommerce;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Ecommerce\StoreInventoryBatchRequest;
use App\Http\Requests\Admin\Ecommerce\StoreManufacturingBatchRequest;
use App\Http\Requests\Admin\Ecommerce\UpdateInventoryBatchRequest;
use App\Http\Requests\Admin\Ecommerce\UpdateManufacturingBatchRequest;
use App\Models\Inventory;
use App\Models\InventoryBatch;
use App\Models\ManufacturingBatch;
use App\Models\OrderItemBatchAllocation;
use App\Models\Product;
use App\Services\InventoryBatchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Admin Inventory & Batch Control controller with multi-product production batches,
 * expiry alerts, quarantine switches, and recall order traceability.
 */
class InventoryController extends Controller
{
    public function index(Request $request, InventoryBatchService $batchService): View
    {
        $search = trim($request->string('search')->toString());
        $productId = $request->integer('product_id');
        $expiryStatus = $request->string('expiry_status')->toString() ?: 'all';
        $requestedTab = $request->string('tab')->toString();

        // Default landing tab is Product Stock Summary ('products'), while dashboard alert links
        // filtering by expiry_status or product_id jump straight into SKU Batch Lines unless overridden.
        if (in_array($requestedTab, ['products', 'sku', 'masters'], true)) {
            $activeTab = $requestedTab;
        } elseif ($expiryStatus !== 'all' || $productId > 0 || $request->has('page')) {
            $activeTab = 'sku';
        } elseif ($request->has('masters_page')) {
            $activeTab = 'masters';
        } else {
            $activeTab = 'products';
        }

        $today = Carbon::today()->toDateString();
        $expiringBatchIds = $batchService->expiringBatchIds(false);
        $expiringWithStockIds = $batchService->expiringBatchIds(true);

        $emptyPaginator = static fn (int $perPage, string $pageName = 'page') => new LengthAwarePaginator(
            [],
            0,
            $perPage,
            1,
            ['path' => $request->url(), 'pageName' => $pageName, 'query' => $request->query()]
        );

        $masterBatches = $emptyPaginator(15, 'masters_page');
        $batches = $emptyPaginator(20, 'page');
        $productStocks = $emptyPaginator(20, 'products_page');
        $skuBatchStats = collect();

        if ($activeTab === 'masters') {
            $masterBatches = ManufacturingBatch::query()
                ->withCount('items')
                ->withSum('items as total_received_qty', 'qty_received')
                ->withSum('items as total_available_qty', 'qty_available')
                ->withSum('items as total_allocated_qty', 'qty_allocated')
                ->with(['createdBy:id,name', 'items' => fn ($q) => $q->limit(5)->with(['product:id,name', 'productVariant:id,name'])])
                ->when($productId > 0, fn ($q) => $q->whereHas('items', fn ($iq) => $iq->where('product_id', $productId)))
                ->when($search !== '', function ($q) use ($search) {
                    $like = '%'.$search.'%';
                    $q->where(function ($sub) use ($like) {
                        $sub->where('batch_no', 'like', $like)
                            ->orWhere('manufacturer_name', 'like', $like)
                            ->orWhereHas('items.product', fn ($pq) => $pq->where('name', 'like', $like)->orWhere('sku', 'like', $like))
                            ->orWhereHas('items.productVariant', fn ($vq) => $vq->where('name', 'like', $like)->orWhere('sku', 'like', $like));
                    });
                })
                ->orderBy('default_expiry_date')
                ->orderByDesc('id')
                ->paginate(15, ['*'], 'masters_page')
                ->appends(['tab' => 'masters'])
                ->withQueryString();
        } elseif ($activeTab === 'sku') {
            $batches = InventoryBatch::query()
                ->with([
                    'manufacturingBatch:id,batch_no,is_active',
                    'product:id,name,sku,is_combo,expiry_alert_days',
                    'productVariant:id,product_id,name,sku',
                    'createdBy:id,name',
                ])
                ->when($productId > 0, fn ($q) => $q->where('product_id', $productId))
                ->when($search !== '', function ($q) use ($search) {
                    $like = '%'.$search.'%';
                    $q->where(function ($sub) use ($like) {
                        $sub->where('batch_no', 'like', $like)
                            ->orWhere('manufacturer_name', 'like', $like)
                            ->orWhereHas('product', fn ($pq) => $pq->where('name', 'like', $like)->orWhere('sku', 'like', $like))
                            ->orWhereHas('productVariant', fn ($vq) => $vq->where('name', 'like', $like)->orWhere('sku', 'like', $like));
                    });
                })
                ->when($expiryStatus !== 'all', function ($q) use ($expiryStatus, $today, $expiringBatchIds) {
                    match ($expiryStatus) {
                        'valid' => $q->active()->whereDate('expiry_date', '>', $today),
                        'expiring_soon' => $q->whereIn('id', $expiringBatchIds === [] ? [0] : $expiringBatchIds),
                        'expired' => $q->whereDate('expiry_date', '<=', $today),
                        'quarantined' => $q->where(function ($qq) {
                            $qq->where('is_active', false)
                                ->orWhereHas('manufacturingBatch', fn ($mq) => $mq->where('is_active', false));
                        }),
                        default => null,
                    };
                })
                ->orderBy('expiry_date')
                ->orderByDesc('id')
                ->paginate(20, ['*'], 'page')
                ->appends(['tab' => 'sku'])
                ->withQueryString();
        } else {
            $productStocks = Inventory::query()
                ->with([
                    'product:id,name,sku,is_combo,is_active,expiry_alert_days',
                    'productVariant:id,product_id,name,sku,is_active',
                ])
                ->whereHas('product', fn ($pq) => $pq->where(fn ($sub) => $sub->where('is_combo', false)->orWhereNull('is_combo')))
                ->when($productId > 0, fn ($q) => $q->where('product_id', $productId))
                ->when($search !== '', function ($q) use ($search) {
                    $like = '%'.$search.'%';
                    $q->where(function ($sub) use ($like) {
                        $sub->whereHas('product', fn ($pq) => $pq->where('name', 'like', $like)->orWhere('sku', 'like', $like))
                            ->orWhereHas('productVariant', fn ($vq) => $vq->where('name', 'like', $like)->orWhere('sku', 'like', $like));
                    });
                })
                ->orderBy('stock_qty')
                ->orderBy('product_id')
                ->orderBy('id')
                ->paginate(20, ['*'], 'products_page')
                ->appends(['tab' => 'products'])
                ->withQueryString();

            $pageProductIds = collect($productStocks->items())->pluck('product_id')->unique()->filter()->values()->all();
            if ($pageProductIds !== []) {
                $skuBatchStats = InventoryBatch::query()
                    ->whereIn('product_id', $pageProductIds)
                    ->select([
                        'product_id',
                        'product_variant_id',
                        DB::raw('COUNT(*) as batch_count'),
                        DB::raw("SUM(CASE WHEN is_active = 1 AND DATE(expiry_date) > '{$today}' THEN qty_available ELSE 0 END) as valid_available_qty"),
                        DB::raw('SUM(qty_allocated) as total_allocated_qty'),
                        DB::raw('SUM(qty_received) as total_received_qty'),
                        DB::raw("SUM(CASE WHEN DATE(expiry_date) <= '{$today}' THEN qty_available ELSE 0 END) as expired_units"),
                        DB::raw("MIN(CASE WHEN is_active = 1 AND DATE(expiry_date) > '{$today}' AND qty_available > 0 THEN expiry_date ELSE NULL END) as earliest_valid_expiry"),
                    ])
                    ->groupBy('product_id', 'product_variant_id')
                    ->get()
                    ->keyBy(fn ($row) => ((int) $row->product_id).':'.($row->product_variant_id ? (int) $row->product_variant_id : 'base'));
            }
        }

        $kpis = [
            'active_batches' => InventoryBatch::active()->notExpired()->where('qty_available', '>', 0)->count(),
            'sellable_units' => (int) InventoryBatch::active()->notExpired()->sum('qty_available'),
            'expiring_soon' => count($expiringWithStockIds),
            'expired_units' => (int) InventoryBatch::expired()->sum('qty_available'),
            'master_batches' => ManufacturingBatch::where('is_active', true)->count(),
            'sku_count' => Inventory::whereHas('product', fn ($pq) => $pq->where(fn ($sub) => $sub->where('is_combo', false)->orWhereNull('is_combo')))->count(),
        ];

        $statusCounts = [
            'all' => InventoryBatch::count(),
            'valid' => InventoryBatch::active()->whereDate('expiry_date', '>', $today)->count(),
            'expiring_soon' => count($expiringBatchIds),
            'expired' => InventoryBatch::whereDate('expiry_date', '<=', $today)->count(),
            'quarantined' => InventoryBatch::where(function ($qq) {
                $qq->where('is_active', false)
                    ->orWhereHas('manufacturingBatch', fn ($mq) => $mq->where('is_active', false));
            })->count(),
        ];

        $products = Product::query()
            ->where(fn ($q) => $q->where('is_combo', false)->orWhereNull('is_combo'))
            ->with(['variants' => fn ($q) => $q->where('is_active', true)->orderBy('id')->select('id', 'product_id', 'name', 'sku')])
            ->orderBy('name')
            ->get(['id', 'name', 'sku']);

        $existingMasters = ManufacturingBatch::query()
            ->where('is_active', true)
            ->orderByDesc('id')
            ->limit(50)
            ->get(['id', 'batch_no', 'mfg_date', 'default_expiry_date', 'manufacturer_name']);

        return view('admin.ecommerce.inventory.index', [
            'activeTab' => $activeTab,
            'productStocks' => $productStocks,
            'skuBatchStats' => $skuBatchStats,
            'masterBatches' => $masterBatches,
            'existingMasters' => $existingMasters,
            'batches' => $batches,
            'kpis' => $kpis,
            'statusCounts' => $statusCounts,
            'products' => $products,
            'search' => $search,
            'selectedProductId' => $productId,
            'expiryStatus' => $expiryStatus,
            'minShelfDays' => $batchService->minShelfDays(),
        ]);
    }

    public function storeMasterBatch(StoreManufacturingBatchRequest $request, InventoryBatchService $batchService): RedirectResponse
    {
        $master = $batchService->createOrAppendManufacturingBatch($request->validated(), (int) $request->user('admin')->id);

        return redirect()
            ->route('admin.ecommerce.inventory.masters.show', $master)
            ->with('success', "Production Batch {$master->batch_no} saved with {$master->items->count()} product line(s).");
    }

    public function showMasterBatch(ManufacturingBatch $manufacturingBatch): View
    {
        $manufacturingBatch->load([
            'createdBy:id,name',
            'items.product:id,name,sku',
            'items.productVariant:id,name,sku',
        ]);

        $batchLineIds = $manufacturingBatch->items->pluck('id')->all();

        $allocations = OrderItemBatchAllocation::query()
            ->whereIn('inventory_batch_id', $batchLineIds ?: [0])
            ->with(['order.user:id,name,phone,email', 'orderItem:id,order_id,product_name,sku,quantity', 'allocatedBy:id,name'])
            ->latest('allocated_at')
            ->paginate(25);

        $products = Product::query()
            ->where(fn ($q) => $q->where('is_combo', false)->orWhereNull('is_combo'))
            ->with(['variants' => fn ($q) => $q->where('is_active', true)->orderBy('id')->select('id', 'product_id', 'name', 'sku')])
            ->orderBy('name')
            ->get(['id', 'name', 'sku']);

        return view('admin.ecommerce.inventory.master-show', [
            'master' => $manufacturingBatch,
            'allocations' => $allocations,
            'products' => $products,
        ]);
    }

    public function updateMasterBatch(
        UpdateManufacturingBatchRequest $request,
        ManufacturingBatch $manufacturingBatch,
        InventoryBatchService $batchService
    ): RedirectResponse {
        $updated = $batchService->updateManufacturingBatch($manufacturingBatch, $request->validated());

        return back()->with('success', "Master Batch {$updated->batch_no} updated across all included products.");
    }

    public function toggleMasterStatus(ManufacturingBatch $manufacturingBatch, InventoryBatchService $batchService): RedirectResponse
    {
        $updated = $batchService->toggleMasterStatus($manufacturingBatch, ! $manufacturingBatch->is_active);
        $state = $updated->is_active ? 'activated across all SKUs' : 'quarantined/recalled across all SKUs';

        return back()->with('success', "Master Batch {$updated->batch_no} has been {$state}.");
    }

    public function destroyMasterBatch(ManufacturingBatch $manufacturingBatch, InventoryBatchService $batchService): RedirectResponse
    {
        $batchNo = $manufacturingBatch->batch_no;
        $batchService->deleteManufacturingBatch($manufacturingBatch);

        return redirect()
            ->route('admin.ecommerce.inventory.index')
            ->with('success', "Master Batch {$batchNo} deleted cleanly.");
    }

    public function storeBatch(StoreInventoryBatchRequest $request, InventoryBatchService $batchService): RedirectResponse
    {
        $batch = $batchService->createBatch($request->validated(), (int) $request->user('admin')->id);

        return back()->with('success', "Batch {$batch->batch_no} added with {$batch->qty_received} unit(s).");
    }

    public function updateBatch(UpdateInventoryBatchRequest $request, InventoryBatch $batch, InventoryBatchService $batchService): RedirectResponse
    {
        $updated = $batchService->updateBatch($batch, $request->validated());

        return back()->with('success', "Batch {$updated->batch_no} updated successfully.");
    }

    public function toggleBatchStatus(InventoryBatch $batch, InventoryBatchService $batchService): RedirectResponse
    {
        $updated = $batchService->toggleBatchStatus($batch, ! $batch->is_active);
        $state = $updated->is_active ? 'activated' : 'quarantined/deactivated';

        return back()->with('success', "Batch item {$updated->batch_no} has been {$state}.");
    }

    public function destroyBatch(InventoryBatch $batch, InventoryBatchService $batchService): RedirectResponse
    {
        $batchNo = $batch->batch_no;
        $batchService->deleteBatch($batch);

        return back()->with('success', "Batch item {$batchNo} deleted cleanly.");
    }

    /** Displays single SKU batch provenance and every customer/order allocated from it. */
    public function showBatch(InventoryBatch $batch): View
    {
        $batch->load(['manufacturingBatch', 'product:id,name,sku', 'productVariant:id,name,sku', 'createdBy:id,name']);

        $allocations = OrderItemBatchAllocation::query()
            ->where('inventory_batch_id', $batch->id)
            ->with(['order.user:id,name,phone,email', 'orderItem:id,order_id,product_name,sku,quantity', 'allocatedBy:id,name'])
            ->latest('allocated_at')
            ->paginate(25);

        return view('admin.ecommerce.inventory.batch-show', [
            'batch' => $batch,
            'allocations' => $allocations,
        ]);
    }
}
