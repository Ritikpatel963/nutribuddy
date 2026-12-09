<?php

namespace App\Http\Controllers\Api\Webhooks;

use App\Http\Controllers\Controller;
use App\Models\ProductSubscription;
use App\Models\WebhookEvent;
use App\Services\Payments\CashfreeSubscriptionService;
use App\Services\ProductSubscriptionFulfillmentService;
use App\Services\Subscriptions\ProductSubscriptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProductSubscriptionWebhookController extends Controller
{
    public function __construct(
        protected CashfreeSubscriptionService $cashfreeService,
        protected ProductSubscriptionFulfillmentService $fulfillmentService,
        protected ProductSubscriptionService $subscriptionService,
    ) {}

    /**
     * Handle Cashfree Product Subscription AutoPay Webhook.
     * POST /webhooks/cashfree/product-subscription
     */
    public function handle(Request $request): JsonResponse
    {
        $rawPayload = (string) $request->getContent();
        $signature = $request->header('x-webhook-signature') ?: $request->header('x-cashfree-signature');
        $timestamp = $request->header('x-webhook-timestamp') ?: $request->header('x-cashfree-timestamp');

        // Enforce strict signature & replay timestamp validation across local, staging, and production (skipped only in automated unit tests).
        if (! (app()->environment('testing') && app()->runningUnitTests())) {
            if (! $this->cashfreeService->verifyWebhookSignature($rawPayload, $signature, $timestamp)) {
                Log::warning('Cashfree product subscription webhook signature verification failed.');

                return response()->json(['error' => 'Invalid signature'], 400);
            }

            if (! $this->cashfreeService->webhookTimestampIsValid($timestamp, 300)) {
                Log::warning('Cashfree product subscription webhook timestamp expired.');

                return response()->json(['error' => 'Expired webhook timestamp'], 400);
            }
        }

        $payload = json_decode($rawPayload, true) ?: $request->all();
        $eventType = strtoupper((string) ($payload['type'] ?? $payload['event'] ?? 'UNKNOWN'));

        $subId = $payload['data']['subscription_details']['subscription_id']
            ?? $payload['data']['subscription']['subscription_id']
            ?? $payload['data']['subscription_id']
            ?? null;

        if (! $subId) {
            return response()->json(['status' => 'ignored_no_subscription_id']);
        }

        $paymentData = $payload['data']['payment'] ?? $payload['data'] ?? [];
        $cfPaymentId = (string) ($paymentData['cf_payment_id'] ?? $paymentData['payment_id'] ?? '');
        $eventKey = 'psub:' . hash('sha256', "{$subId}:{$eventType}:{$cfPaymentId}:{$timestamp}");

        $existingEvent = WebhookEvent::where('event_key', $eventKey)->first();
        if ($existingEvent && $existingEvent->processed) {
            return response()->json(['status' => 'already_processed']);
        }

        $subscription = ProductSubscription::with(['plan', 'variant.product.taxRate'])
            ->where('cashfree_subscription_id', $subId)
            ->orWhere('cf_sub_reference', $subId)
            ->first();

        if (! $subscription) {
            Log::warning('Product subscription not found for Cashfree ID', ['sub_id' => $subId, 'type' => $eventType]);

            return response()->json(['status' => 'subscription_not_found'], 404);
        }

        $webhookEvent = WebhookEvent::updateOrCreate(
            ['event_key' => $eventKey],
            [
                'event_type' => $eventType,
                'payload' => [
                    'type' => $eventType,
                    'subscription_id' => $subId,
                    'cf_payment_id' => $cfPaymentId ?: null,
                ],
                'processed' => false,
                'received_at' => now(),
            ]
        );

        // Handle AutoPay Cycle Payment Success
        if (in_array($eventType, ['SUBSCRIPTION_PAYMENT_SUCCESS', 'PAYMENT_SUCCESS_WEBHOOK', 'PAYMENT_SUCCESS', 'SUBSCRIPTION_CHARGE_SUCCESS'], true)) {
            $paymentIdToSave = $cfPaymentId !== '' ? $cfPaymentId : ('PAY_' . time());
            $defaultAmount = $subscription->cycles_completed === 0 ? $subscription->month_1_price : $subscription->recurring_price;
            $amount = (float) ($paymentData['payment_amount'] ?? $paymentData['amount'] ?? $defaultAmount);
            $paymentType = isset($paymentData['payment_type']) ? (string) $paymentData['payment_type'] : null;
            $authAmountRefund = data_get(
                $paymentData,
                'authorization_details.authorization_amount_refund',
                data_get($payload, 'data.authorization_details.authorization_amount_refund')
            );

            if ($this->subscriptionService->isTokenAuthorizationOnlyPayment($subscription, $amount, $paymentType, $authAmountRefund)) {
                Log::warning('Ignored Cashfree token authorization webhook payment for product subscription.', [
                    'subscription_id' => $subscription->id,
                    'cf_sub_reference' => $subscription->cf_sub_reference,
                    'cf_payment_id' => $paymentIdToSave,
                    'payment_type' => $paymentType,
                    'amount' => $amount,
                ]);
                $webhookEvent->update(['processed' => true]);

                return response()->json(['status' => 'ignored_token_auth_payment']);
            }

            $cycle = max(1, (int) ($payload['data']['subscription_details']['current_cycle'] ?? ($subscription->cycles_completed + 1)));

            $order = $this->fulfillmentService->fulfillCycle($subscription, $cycle, $amount, $paymentIdToSave);
            $webhookEvent->update(['processed' => true]);

            return response()->json([
                'status' => 'success',
                'order_id' => $order?->id,
                'cycle' => $cycle,
            ]);
        }

        // Handle AutoPay Cycle Debit Failure
        if (in_array($eventType, ['SUBSCRIPTION_PAYMENT_FAILED', 'PAYMENT_FAILED_WEBHOOK', 'SUBSCRIPTION_CHARGE_FAILED'], true)) {
            $reason = (string) ($paymentData['failure_reason'] ?? $paymentData['payment_message'] ?? 'AutoPay debit failed');
            DB::transaction(function () use ($subscription, $cfPaymentId, $reason, $webhookEvent): void {
                $locked = ProductSubscription::whereKey($subscription->id)->lockForUpdate()->firstOrFail();
                $locked->update([
                    'last_payment_status' => 'FAILED',
                    'last_payment_id' => $cfPaymentId !== '' ? $cfPaymentId : $locked->last_payment_id,
                    'last_payment_failure_reason' => mb_substr($reason, 0, 500),
                ]);
                $webhookEvent->update(['processed' => true]);
            });

            return response()->json(['status' => 'payment_failed_recorded']);
        }

        // Handle Mandate Status Changes (Pause, Resume, Cancel, Expire, Complete, Hold)
        $mappedStatus = null;
        if ($eventType === 'SUBSCRIPTION_STATUS_CHANGE') {
            $rawStatus = (string) ($payload['data']['subscription_details']['subscription_status'] ?? $payload['data']['status'] ?? '');
            $mappedStatus = $this->subscriptionService->mapGatewayStatus($rawStatus);
        } elseif (in_array($eventType, ['SUBSCRIPTION_CANCELLED', 'SUBSCRIPTION_TERMINATED'], true)) {
            $mappedStatus = 'CANCELLED';
        } elseif ($eventType === 'SUBSCRIPTION_PAUSED') {
            $mappedStatus = 'PAUSED';
        } elseif ($eventType === 'SUBSCRIPTION_ACTIVATED') {
            $mappedStatus = 'ACTIVE';
        }

        if ($mappedStatus) {
            DB::transaction(function () use ($subscription, $mappedStatus, $payload, $webhookEvent): void {
                $locked = ProductSubscription::whereKey($subscription->id)->lockForUpdate()->firstOrFail();
                $updates = ['status' => $mappedStatus];

                if ($mappedStatus === 'PAUSED') {
                    $updates['paused_at'] = $locked->paused_at ?: now();
                } elseif ($mappedStatus === 'ACTIVE') {
                    $updates['resumed_at'] = now();
                    if (! empty($payload['data']['subscription_details']['next_schedule_date'])) {
                        $updates['next_billing_at'] = $payload['data']['subscription_details']['next_schedule_date'];
                    }
                } elseif (in_array($mappedStatus, ['CANCELLED', 'EXPIRED', 'COMPLETED'], true)) {
                    $updates['next_billing_at'] = null;
                    if ($mappedStatus === 'CANCELLED') {
                        $updates['cancelled_at'] = $locked->cancelled_at ?: now();
                    }
                }

                $locked->update($updates);
                $webhookEvent->update(['processed' => true]);
            });

            return response()->json(['status' => strtolower($mappedStatus)]);
        }

        $webhookEvent->update(['processed' => true]);

        return response()->json(['status' => 'event_acknowledged']);
    }
}
