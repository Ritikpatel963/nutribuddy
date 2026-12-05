<?php

namespace App\Http\Controllers\Admin\Nutrition;

use App\Http\Controllers\Controller;
use App\Models\DietSubscription;
use App\Models\SubscriptionPlan;
use App\Services\Nutrition\AdminDietSubscriptionTableService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class DietSubscriptionController extends Controller
{
    use \App\Http\Controllers\Admin\ResourceWritesDisabled;
    use \App\Http\Controllers\Admin\ResourceIndexFallbacks;
    public function index()
    {
        $plans = SubscriptionPlan::query()->orderBy('name')->get(['id', 'name']);
        $statuses = DietSubscription::query()->select('status')->distinct()->orderBy('status')->pluck('status');
        $paymentStatuses = DietSubscription::query()->select('payment_status')->distinct()->orderBy('payment_status')->pluck('payment_status');

        return view('admin.nutrition.diet-subscriptions.index', compact('plans', 'statuses', 'paymentStatuses'));
    }

    public function data(Request $request, AdminDietSubscriptionTableService $table): JsonResponse
    {
        return response()->json($table->paginate($request));
    }

    public function show($id)
    {
        $subscription = DietSubscription::with(['user', 'subscriptionPlan', 'child'])->findOrFail($id);
        $assessments = $subscription->child
            ? $subscription->child->assessments()->with('answers.question')->latest()->paginate(5)
            : collect();

        return view('admin.nutrition.diet-subscriptions.show', compact('subscription', 'assessments'));
    }

    public function pause(DietSubscription $subscription, \App\Services\Payments\CashfreeSubscriptionService $cashfree)
    {
        return $this->applyLifecycleAction($subscription, $cashfree, 'pause', "Subscription #{$subscription->id} has been paused successfully.");
    }

    public function resume(DietSubscription $subscription, \App\Services\Payments\CashfreeSubscriptionService $cashfree)
    {
        return $this->applyLifecycleAction($subscription, $cashfree, 'resume', "Subscription #{$subscription->id} has been resumed successfully.");
    }

    public function cancel(DietSubscription $subscription, \App\Services\Payments\CashfreeSubscriptionService $cashfree)
    {
        return $this->applyLifecycleAction($subscription, $cashfree, 'cancel', "Subscription #{$subscription->id} has been cancelled successfully.");
    }

    private function applyLifecycleAction(
        DietSubscription $dietSub,
        \App\Services\Payments\CashfreeSubscriptionService $cashfree,
        string $action,
        string $successMessage
    ) {
        $gwSub = $dietSub->razorpay_order_id
            ? \App\Models\Subscription::where('cashfree_subscription_id', $dietSub->razorpay_order_id)->first()
            : null;

        try {
            $cashfree->transitionDietSubscription($gwSub, $dietSub, $action, 'admin');

            return back()->with('success', $successMessage);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("Cashfree admin {$action} failed: " . $e->getMessage());

            return back()->with('error', $e->getMessage());
        }
    }

    public function syncStatus(DietSubscription $subscription, \App\Services\Payments\CashfreeSubscriptionService $cashfree)
    {
        $subId = $subscription->razorpay_order_id;
        if (! $subId || ! str_starts_with($subId, 'sub_')) {
            return back()->with('error', 'This subscription is not linked to a Cashfree subscription ID.');
        }

        try {
            $cfData = $cashfree->getSubscription($subId);
            $cfStatus = strtoupper(str_replace(' ', '_', $cfData['subscription_status'] ?? ''));

            $localStatus = match ($cfStatus) {
                'ACTIVE' => 'active',
                'PAUSED', 'CUSTOMER_PAUSED' => 'paused',
                'CANCELLED', 'CUSTOMER_CANCELLED' => 'cancelled',
                'COMPLETED', 'EXPIRED' => 'expired',
                default => strtolower($cfStatus),
            };

            $updateData = ['status' => $localStatus];
            if (DietSubscription::supportsPausedByColumn()) {
                if ($cfStatus === 'CUSTOMER_PAUSED') {
                    $updateData['paused_by'] = 'user';
                } elseif (in_array($localStatus, ['active', 'cancelled', 'expired'], true)) {
                    $updateData['paused_by'] = null;
                }
            }
            if ($localStatus === 'cancelled' && ! $subscription->cancelled_at) {
                $updateData['cancelled_at'] = now();
            }
            if ($localStatus === 'active' && $subscription->payment_status !== 'paid') {
                $updateData['payment_status'] = 'paid';
            }
            $subscription->update($updateData);

            \App\Models\Subscription::where('cashfree_subscription_id', $subId)->update([
                'status' => $cfStatus,
                'cf_subscription_id' => $cfData['cf_subscription_id'] ?? null,
            ]);

            $statusText = match ($cfStatus) {
                'CUSTOMER_PAUSED' => 'CUSTOMER PAUSED (Paused by customer via UPI app)',
                'CUSTOMER_CANCELLED' => 'CUSTOMER CANCELLED (Cancelled by customer via UPI app)',
                default => $cfStatus,
            };

            return back()->with('success', "Subscription status synced from Cashfree: {$statusText}");
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Cashfree sync status failed: ' . $e->getMessage());
            return back()->with('error', 'Failed to sync with Cashfree: ' . $e->getMessage());
        }
    }
}
