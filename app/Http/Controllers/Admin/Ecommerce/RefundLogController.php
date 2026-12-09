<?php

namespace App\Http\Controllers\Admin\Ecommerce;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\RefundApiLog;
use App\Services\Payments\RefundProcessingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RefundLogController extends Controller
{
    public function index(Request $request): View
    {
        $provider = trim($request->string('provider')->toString());
        $status = trim($request->string('status')->toString());
        $direction = trim($request->string('direction')->toString());
        $search = trim($request->string('search')->toString());
        $unresolvedOnly = $request->boolean('unresolved');

        $query = RefundApiLog::query()
            ->with([
                'order:id,order_number,customer_name,payment_method,payment_status,grand_total',
                'orderReturn:id,return_number,status,gateway_refund_status',
                'payment:id,status,amount,provider,gateway_refund_id,merchant_refund_id',
                'initiatedBy:id,name',
            ])
            ->latest('created_at')
            ->latest('id');

        $query
            ->when($provider !== '', fn ($q) => $q->where('provider', $provider))
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($direction !== '', fn ($q) => $q->where('direction', $direction))
            ->when($unresolvedOnly, fn ($q) => $q->whereIn('status', ['failed', 'error'])->whereNull('resolved_at'))
            ->when($search !== '', function ($q) use ($search): void {
                $like = '%'.$search.'%';
                $q->where(function ($sub) use ($like): void {
                    $sub->where('gateway_refund_id', 'like', $like)
                        ->orWhere('merchant_refund_id', 'like', $like)
                        ->orWhere('gateway_order_id', 'like', $like)
                        ->orWhere('gateway_payment_id', 'like', $like)
                        ->orWhere('error_message', 'like', $like)
                        ->orWhereHas('order', fn ($oq) => $oq->where('order_number', 'like', $like))
                        ->orWhereHas('orderReturn', fn ($rq) => $rq->where('return_number', 'like', $like));
                });
            });

        $logs = $query->paginate(30)->withQueryString();

        $summary = [
            'total' => RefundApiLog::query()->count(),
            'unresolved_errors' => RefundApiLog::query()->whereIn('status', ['failed', 'error'])->whereNull('resolved_at')->count(),
            'pending' => RefundApiLog::query()->whereIn('status', ['queued', 'pending'])->count(),
            'success' => RefundApiLog::query()->where('status', 'success')->count(),
        ];

        return view('admin.ecommerce.refund-logs.index', compact(
            'logs',
            'summary',
            'provider',
            'status',
            'direction',
            'search',
            'unresolvedOnly'
        ));
    }

    public function retry(Request $request, Payment $payment, RefundProcessingService $refunds): RedirectResponse
    {
        try {
            $refunds->retryRefundPayment($payment, (int) $request->user('admin')->id);

            return back()->with('success', 'Gateway refund queued for retry.');
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first() ?: 'Cannot retry refund.');
        }
    }

    public function sync(Request $request, Payment $payment, RefundProcessingService $refunds): RedirectResponse
    {
        $result = $refunds->syncRefundStatus($payment, (int) $request->user('admin')->id);

        return back()->with(
            $result['status'] === 'error' || $result['status'] === 'failed' ? 'error' : 'success',
            $result['message']
        );
    }

    public function resolve(RefundApiLog $refundApiLog): RedirectResponse
    {
        $refundApiLog->forceFill(['resolved_at' => now()])->save();

        return back()->with('success', 'Refund API error log marked as resolved.');
    }
}
