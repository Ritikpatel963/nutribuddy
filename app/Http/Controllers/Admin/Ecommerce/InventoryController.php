<?php

namespace App\Http\Controllers\Admin\Ecommerce;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Ecommerce\StoreInventoryBatchRequest;
use App\Http\Requests\Admin\Ecommerce\UpdateInventoryBatchRequest;
use App\Models\InventoryBatch;
use App\Models\OrderItemBatchAllocation;
use App\Models\Product;
use App\Services\InventoryBatchService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Admin Inventory & Batch Control controller with expiry alerts and recall order traceability.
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

        $batches = InventoryBatch::query()
            ->with(['product:id,name,sku,is_combo', 'productVariant:id,product_id,name,sku', 'createdBy:id,name'])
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
                    'valid' => $q->where('is_active', true)->whereDate('expiry_date', '>', $today),
                    'expiring_soon' => $q->where('is_active', true)->whereDate('expiry_date', '>', $today)->whereDate('expiry_date', '<=', $soonThreshold),
                    'expired' => $q->whereDate('expiry_date', '<=', $today),
                    'quarantined' => $q->where('is_active', false),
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
        ];

        $products = Product::query()
            ->where(fn ($q) => $q->where('is_combo', false)->orWhereNull('is_combo'))
            ->with(['variants' => fn ($q) => $q->where('is_active', true)->orderBy('id')->select('id', 'product_id', 'name', 'sku')])
            ->orderBy('name')
            ->get(['id', 'name', 'sku']);

        return view('admin.ecommerce.inventory.index', [
            'batches' => $batches,
            'kpis' => $kpis,
            'products' => $products,
            'search' => $search,
            'selectedProductId' => $productId,
            'expiryStatus' => $expiryStatus,
            'minShelfDays' => $batchService->minShelfDays(),
        ]);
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

        return back()->with('success', "Batch {$updated->batch_no} has been {$state}.");
    }

    public function destroyBatch(InventoryBatch $batch, InventoryBatchService $batchService): RedirectResponse
    {
        $batchNo = $batch->batch_no;
        $batchService->deleteBatch($batch);

        return back()->with('success', "Batch {$batchNo} deleted cleanly.");
    }

    /** Displays batch provenance and every customer/order allocated from this batch for issue or recall tracking. */
    public function showBatch(InventoryBatch $batch): View
    {
        $batch->load(['product:id,name,sku', 'productVariant:id,name,sku', 'createdBy:id,name']);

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
