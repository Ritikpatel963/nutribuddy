<?php

namespace App\Http\Controllers\Admin\Ecommerce;

use App\Exports\Orders\OrdersExport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Ecommerce\UpdateOrderStatusRequest;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\Order;
use App\Services\Ecommerce\OrderWorkflowService;
use App\Services\InventoryBatchService;
use App\Services\Notifications\OrderNotificationService;
use App\Services\Payments\RefundProcessingService;
use App\Support\OrderFlow;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $status = trim($request->string('status')->toString());
        $paymentStatus = trim($request->string('payment_status')->toString());
        $search = trim($request->string('search')->toString());
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');

        $query = Order::with(['user:id,name,email', 'coupon:id,code', 'items.product:id,name,flavor,pack_size', 'items.productVariant:id,name'])
            ->withCount('items')
            ->latest();

        $this->applyFilters($query, $request);

        $orders = $query->paginate(20)->withQueryString();

        $statusCounts = Order::query()
            ->selectRaw('status, COUNT(*) as aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        return view('admin.ecommerce.orders.index', [
            'orders' => $orders,
            'statuses' => OrderFlow::ORDER_STATUSES,
            'paymentStatuses' => OrderFlow::PAYMENT_STATUSES,
            'fulfillmentStatuses' => OrderFlow::FULFILLMENT_STATUSES,
            'statusCounts' => $statusCounts,
            'totalOrdersCount' => (int) $statusCounts->sum(),
            'selectedStatus' => $status,
            'selectedPaymentStatus' => $paymentStatus,
            'search' => $search,
            'fromDate' => $fromDate,
            'toDate' => $toDate,
        ]);
    }

    public function export(Request $request): BinaryFileResponse
    {
        $status = trim($request->string('status')->toString());
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');

        $ordersQuery = Order::query()
            ->with(['items.product:id,name', 'items.productVariant:id,name'])
            ->withCount('items')
            ->latest();

        $this->applyFilters($ordersQuery, $request);

        $filename = 'orders-export-'.now()->format('Y-m-d-His').'.xlsx';

        return Excel::download(new OrdersExport($ordersQuery, [
            'status' => $status,
            'from_date' => $fromDate,
            'to_date' => $toDate,
        ]), $filename);
    }

    private function applyFilters($query, Request $request): void
    {
        $status = trim($request->string('status')->toString());
        $paymentStatus = trim($request->string('payment_status')->toString());
        $paymentMethod = trim($request->string('payment_method')->toString());
        $search = trim($request->string('search')->toString());
        $fromDate = $request->input('from_date');
        $toDate = $request->input('to_date');

        $query
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($paymentStatus !== '', fn ($q) => $q->where('payment_status', $paymentStatus))
            ->when($paymentMethod !== '', fn ($q) => $q->where('payment_method', $paymentMethod))
            ->when($fromDate, fn ($q) => $q->whereDate('created_at', '>=', $fromDate))
            ->when($toDate, fn ($q) => $q->whereDate('created_at', '<=', $toDate))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('order_number', 'like', $like)
                        ->orWhere('customer_name', 'like', $like)
                        ->orWhere('customer_phone', 'like', $like)
                        ->orWhere('customer_email', 'like', $like)
                        ->orWhere('awb_code', 'like', $like);
                });
            });
    }

    public function show(Order $order, InventoryBatchService $batchService): View
    {
        $order->load(['user', 'coupon', 'returns', 'items.product', 'items.productVariant', 'payments', 'refundApiLogs.initiatedBy', 'statusHistories.updatedBy', 'batchAllocations']);

        return view('admin.ecommerce.orders.show', [
            'order' => $order,
            'statuses' => OrderFlow::ORDER_STATUSES,
            'paymentStatuses' => OrderFlow::PAYMENT_STATUSES,
            'fulfillmentStatuses' => OrderFlow::FULFILLMENT_STATUSES,
            'batchRequirements' => $batchService->expandOrderAllocationRequirements($order),
            'batchStatus' => $batchService->hasCompleteBatchAllocations($order),
        ]);
    }

    public function processRefund(Request $request, Order $order, RefundProcessingService $refunds): RedirectResponse
    {
        $validated = $request->validate([
            'refund_amount' => ['nullable', 'numeric', 'min:0.01'],
            'admin_note' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $result = $refunds->initiateForOrder(
                $order,
                (int) $request->user('admin')->id,
                $validated['admin_note'] ?? null,
                isset($validated['refund_amount']) ? (float) $validated['refund_amount'] : null
            );

            return back()->with('success', $result['message']);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first() ?: 'Unable to initiate refund.');
        }
    }

    public function updateStatus(UpdateOrderStatusRequest $request, Order $order, OrderWorkflowService $workflow): RedirectResponse
    {
        $validated = $request->validated();
        try {
            $updated = $workflow->updateStatusByAdmin($order, $validated, (int) $request->user('admin')->id);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            return back()
                ->with('error', $e->getMessage())
                ->withErrors(['status' => $e->getMessage()]);
        }

        if (! $updated) {
            return back()->with('error', 'Invalid order status transition.');
        }

        if ($order->customer_email && ! app(OrderNotificationService::class)->handlesEmailForStatus($order->status)) {
            Mail::to($order->customer_email)->queue(new OrderStatusUpdatedMail($order));
        }

        return back()->with('success', 'Order status updated successfully.');
    }
}
