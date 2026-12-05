<?php

namespace App\Http\Controllers\Admin\Ecommerce;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Ecommerce\StoreInventoryBatchRequest;
use App\Http\Requests\Admin\Ecommerce\StoreManufacturingBatchRequest;
use App\Http\Requests\Admin\Ecommerce\UpdateInventoryBatchRequest;
use App\Http\Requests\Admin\Ecommerce\UpdateManufacturingBatchRequest;
use App\Models\InventoryBatch;
use App\Models\ManufacturingBatch;
use App\Models\OrderItemBatchAllocation;
use App\Models\Product;
use App\Services\InventoryBatchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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

        $today = Carbon::today()->toDateString();
        $soonThreshold = Carbon::today()->addDays(30)->toDateString();

        $masterBatches = ManufacturingBatch::query()
            ->withCount('items')
            ->withSum('items as total_received_qty', 'qty_received')
            ->withSum('items as total_available_qty', 'qty_available')
            ->withSum('items as total_allocated_qty', 'qty_allocated')
            ->with(['createdBy:id,name', 'items.product:id,name', 'items.productVariant:id,name'])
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
            ->paginate(10, ['*'], 'masters_page')
            ->withQueryString();

        $batches = InventoryBatch::query()
            ->with([
                'manufacturingBatch:id,batch_no,is_active',
                'product:id,name,sku,is_combo',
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
            ->when($expiryStatus !== 'all', function ($q) use ($expiryStatus, $today, $soonThreshold) {
                match ($expiryStatus) {
                    'valid' => $q->active()->whereDate('expiry_date', '>', $today),
                    'expiring_soon' => $q->active()->whereDate('expiry_date', '>', $today)->whereDate('expiry_date', '<=', $soonThreshold),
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
            ->paginate(20)
            ->withQueryString();

        $kpis = [
            'active_batches' => InventoryBatch::active()->notExpired()->where('qty_available', '>', 0)->count(),
            'sellable_units' => (int) InventoryBatch::active()->notExpired()->sum('qty_available'),
            'expiring_soon' => InventoryBatch::active()->expiringSoon(30)->where('qty_available', '>', 0)->count(),
            'expired_units' => (int) InventoryBatch::expired()->sum('qty_available'),
            'master_batches' => ManufacturingBatch::where('is_active', true)->count(),
        ];

        $products = Product::query()
            ->where(fn ($q) => $q->where('is_combo', false)->orWhereNull('is_combo'))
            ->with(['variants' => fn ($q) => $q->where('is_active', true)->orderBy('id')->select('id', 'product_id', 'name', 'sku')])
            ->orderBy('name')
            ->get(['id', 'name', 'sku']);

        $existingMasters = ManufacturingBatch::query()
            ->orderByDesc('id')
            ->get(['id', 'batch_no', 'mfg_date', 'default_expiry_date', 'manufacturer_name']);

        return view('admin.ecommerce.inventory.index', [
            'masterBatches' => $masterBatches,
            'existingMasters' => $existingMasters,
            'batches' => $batches,
            'kpis' => $kpis,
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
