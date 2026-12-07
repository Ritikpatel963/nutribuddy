<?php

namespace App\Http\Controllers\Admin\Ecommerce;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Ecommerce\AllocateOrderBatchesRequest;
use App\Models\Order;
use App\Services\InventoryBatchService;
use Illuminate\Http\RedirectResponse;

class OrderBatchAllocationController extends Controller
{
    public function update(
        AllocateOrderBatchesRequest $request,
        Order $order,
        InventoryBatchService $batchService
    ): RedirectResponse {
        $batchService->allocateOrderBatches(
            $order,
            $request->validated('allocations', []),
            (int) $request->user('admin')->id
        );

        return back()->with('success', 'Order batches allocated successfully.');
    }
}
