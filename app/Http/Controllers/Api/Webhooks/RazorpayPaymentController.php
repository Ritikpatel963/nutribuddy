<?php

namespace App\Http\Controllers\Api\Webhooks;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Webhooks\VerifyRazorpayPaymentRequest;
use App\Models\CheckoutIntent;
use App\Models\Order;
use App\Services\Checkout\OrderPlacementService;
use App\Services\Payments\RazorpayPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

class RazorpayPaymentController extends Controller
{
    public function __construct(
        private readonly RazorpayPaymentService $razorpay,
    ) {
    }

    public function verify(VerifyRazorpayPaymentRequest $request, OrderPlacementService $placement): JsonResponse
    {
        $validated = $request->validated();

        if (! empty($validated['intent_uuid'])) {
            $intent = CheckoutIntent::where('user_id', $request->user()->id)
                ->where('uuid', $validated['intent_uuid'])
                ->firstOrFail();

            if (! $this->razorpay->verifySignature($validated)
                || (string) $intent->razorpay_order_id !== (string) $validated['razorpay_order_id']) {
                Log::warning('Razorpay signature verification failed for intent.', ['intent_id' => $intent->id]);
                $this->markIntentFailedIfInitiated($intent->id, 'Payment signature verification failed.');

                return response()->json(['success' => false, 'message' => 'Payment signature verification failed.'], 400);
            }

            try {
                if (! $this->razorpay->isCapturedPaymentForAmount((float) $intent->amount, (string) $intent->razorpay_order_id, $validated)) {
                    $this->markIntentFailedIfInitiated($intent->id, 'Payment is not captured.');

                    return response()->json(['success' => false, 'message' => 'Payment is not captured or does not match this checkout.'], 400);
                }

                $result = $this->razorpay->confirmVerifiedIntent($intent, $validated, $placement);

                if ($result['status'] === 'stock_conflict') {
                    return response()->json([
                        'success' => false,
                        'stock_conflict' => true,
                        'message' => $result['message'] ?? 'Item sold out during payment; refund initiated.',
                    ], 409);
                }

                $order = $result['order'];

                return response()->json([
                    'success' => true,
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'redirect_url' => route('user.orders.detail-page', $order),
                ]);
            } catch (\Throwable $exception) {
                Log::error('Error finalizing Razorpay intent.', [
                    'intent_id' => $intent->id,
                    'message' => $exception->getMessage(),
                ]);

                return response()->json(['success' => false, 'message' => 'Failed to complete order processing. Please retry.'], 500);
            }
        }

        $order = Order::where('user_id', $request->user()->id)->findOrFail($validated['order_id']);

        if (! $this->razorpay->verifySignature($validated)
            || ! $this->razorpay->belongsToOrder((int) $order->id, $validated['razorpay_order_id'])) {
            Log::warning('Razorpay signature verification failed.', [
                'order_id' => $order->id,
            ]);
            return response()->json(['success' => false, 'message' => 'Payment signature verification failed.'], 400);
        }

        try {
            if (! $this->razorpay->isCapturedPaymentForOrder($order, $validated)) {
                return response()->json(['success' => false, 'message' => 'Payment is not captured or does not match this order.'], 400);
            }

            $this->razorpay->confirmVerifiedPayment($order, $validated);
        } catch (\Throwable $exception) {
            Log::error('Error updating order status for Razorpay.', [
                'order_id' => $order->id,
                'message' => $exception->getMessage(),
            ]);
            return response()->json(['success' => false, 'message' => 'Failed to complete order processing.'], 500);
        }

        return response()->json(['success' => true]);
    }

    private function markIntentFailedIfInitiated(int $intentId, string $reason): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($intentId, $reason): void {
            $locked = CheckoutIntent::query()->whereKey($intentId)->lockForUpdate()->first();
            if ($locked && $locked->status === 'initiated') {
                $locked->forceFill(['status' => 'failed', 'failure_reason' => $reason])->save();
            }
        });
    }
}
