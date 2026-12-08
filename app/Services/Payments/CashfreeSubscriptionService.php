<?php

namespace App\Services\Payments;

use App\Models\DietSubscription;
use App\Models\Product;
use App\Models\ProductCashfreeSubscriptionPlan;
use App\Models\ProductSubscriptionPlan;
use App\Models\Subscription;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class CashfreeSubscriptionService
{
    protected string $appId;

    protected string $secretKey;

    protected string $apiVersion;

    protected string $env;

    protected ?string $lastPlanSyncError = null;

    public function __construct()
    {
        $this->appId = (string) (config('services.cashfree.subscription_app_id') ?: config('services.cashfree.app_id'));
        $this->secretKey = (string) (config('services.cashfree.subscription_secret_key') ?: config('services.cashfree.secret_key'));
        $this->apiVersion = (string) config('services.cashfree.api_version', '2025-01-01');
        $this->env = (string) config('services.cashfree.env', 'sandbox');
    }

    public function hasCredentials(): bool
    {
        return $this->appId !== '' && $this->secretKey !== '';
    }

    public function environment(): string
    {
        return $this->env === 'production' ? 'production' : 'sandbox';
    }

    public function baseUrl(): string
    {
        return $this->env === 'production'
            ? 'https://api.cashfree.com/pg'
            : 'https://sandbox.cashfree.com/pg';
    }

    public function client(): PendingRequest
    {
        return Http::acceptJson()
            ->connectTimeout(5)
            ->timeout(15)
            ->withOptions(['verify' => ! app()->environment(['local', 'testing'])])
            ->withHeaders([
                'x-client-id' => $this->appId,
                'x-client-secret' => $this->secretKey,
                'x-api-version' => $this->apiVersion,
                'Content-Type' => 'application/json',
            ]);
    }

    public function lastPlanSyncError(): ?string
    {
        return $this->lastPlanSyncError;
    }

    /**
     * Ensures a plan exists on Cashfree (fetch first or create), handling race conflicts idempotently.
     */
    public function ensurePlan(array $planPayload): array
    {
        $planId = (string) ($planPayload['plan_id'] ?? '');
        if ($planId === '') {
            throw new RuntimeException('Cashfree plan_id is required.');
        }

        try {
            return $this->getPlan($planId, logError: false);
        } catch (\Throwable) {
            try {
                return $this->createPlan($planPayload);
            } catch (\Throwable $createException) {
                // Retry GET once in case concurrent save registered the same plan_id first.
                try {
                    return $this->getPlan($planId, logError: false);
                } catch (\Throwable) {
                    throw $createException;
                }
            }
        }
    }

    /**
     * Syncs all active custom plans (or storewide defaults when no custom plans exist) for one product.
     *
     * @return array{synced: int, failed: int, errors: array<int, string>}
     */
    public function syncAllPlansForProduct(Product $product): array
    {
        $synced = 0;
        $failed = 0;
        $errors = [];

        $product->loadMissing('taxRate');
        $customPlans = $product->subscriptionPlans()->where('is_active', true)->orderBy('sort_order')->get();

        if ($customPlans->isNotEmpty()) {
            foreach ($customPlans as $plan) {
                if (! empty($plan->cashfree_plan_id) && $plan->cashfree_plan_synced_at !== null) {
                    $synced++;

                    continue;
                }

                $updated = $this->syncProductPlan($plan, $product);
                if ($updated->cashfree_plan_synced_at) {
                    $synced++;
                } else {
                    $failed++;
                    if ($this->lastPlanSyncError) {
                        $errors[] = "{$updated->duration_months}M: {$this->lastPlanSyncError}";
                    }
                }
            }

            return compact('synced', 'failed', 'errors');
        }

        $defaultPlans = ProductSubscriptionPlan::whereNull('product_id')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('duration_months')
            ->get();

        foreach ($defaultPlans as $defaultPlan) {
            $mapping = $this->syncDefaultPlanForProduct($defaultPlan, $product);
            if ($mapping->cashfree_plan_synced_at) {
                $synced++;
            } else {
                $failed++;
                if ($this->lastPlanSyncError) {
                    $errors[] = "{$defaultPlan->duration_months}M: {$this->lastPlanSyncError}";
                }
            }
        }

        return compact('synced', 'failed', 'errors');
    }

    /**
     * Ensures the local ProductCashfreeSubscriptionPlan mapping row & version exist without network calls.
     */
    public function prepareDefaultPlanMapping(
        ProductSubscriptionPlan $defaultPlan,
        Product $product,
        bool $bumpVersion = false
    ): ProductCashfreeSubscriptionPlan {
        $mapping = ProductCashfreeSubscriptionPlan::firstOrNew([
            'product_id' => $product->id,
            'plan_id' => $defaultPlan->id,
        ]);

        $version = max(1, (int) ($mapping->exists ? $mapping->cashfree_plan_version : ($defaultPlan->cashfree_plan_version ?: 1)));
        if ($mapping->exists && $bumpVersion) {
            $version++;
            $mapping->cashfree_plan_synced_at = null;
        }

        $mapping->cashfree_plan_version = $version;
        $mapping->cashfree_plan_id = $defaultPlan->expectedCashfreePlanId($product, $version);
        $mapping->save();

        return $mapping;
    }

    /**
     * Pre-registers a product-scoped ProductSubscriptionPlan on Cashfree and stores its cashfree_plan_id.
     */
    public function syncProductPlan(ProductSubscriptionPlan $plan, ?Product $product = null): ProductSubscriptionPlan
    {
        $product = $product ?: $plan->product()->with('taxRate')->first();
        if (! $product) {
            return $plan;
        }

        if ($plan->product_id === null) {
            $this->syncDefaultPlanForProduct($plan, $product);

            return $plan;
        }

        $product->loadMissing('taxRate');
        $planId = $plan->cashfree_plan_id ?: $plan->expectedCashfreePlanId($product);

        if ($plan->cashfree_plan_id !== $planId) {
            $plan->forceFill(['cashfree_plan_id' => $planId])->save();
        }

        if ($this->registerPlanOnGateway($plan, $product, $planId)) {
            $plan->forceFill(['cashfree_plan_synced_at' => now()])->save();
        }

        return $plan->refresh();
    }

    /**
     * Pre-registers and stores the per-product Cashfree plan ID for a storewide default plan (product_id = null).
     */
    public function syncDefaultPlanForProduct(
        ProductSubscriptionPlan $defaultPlan,
        Product $product,
        bool $bumpVersion = false
    ): ProductCashfreeSubscriptionPlan {
        $product->loadMissing('taxRate');

        $mapping = ProductCashfreeSubscriptionPlan::firstOrNew([
            'product_id' => $product->id,
            'plan_id' => $defaultPlan->id,
        ]);

        $version = max(1, (int) ($mapping->exists ? $mapping->cashfree_plan_version : ($defaultPlan->cashfree_plan_version ?: 1)));
        if ($mapping->exists && $bumpVersion) {
            $version++;
            $mapping->cashfree_plan_synced_at = null;
        }

        $planId = $defaultPlan->expectedCashfreePlanId($product, $version);
        $mapping->cashfree_plan_version = $version;
        $mapping->cashfree_plan_id = $planId;
        $mapping->save();

        if (! $mapping->cashfree_plan_synced_at && $this->registerPlanOnGateway($defaultPlan, $product, $planId)) {
            $mapping->forceFill(['cashfree_plan_synced_at' => now()])->save();
        }

        return $mapping->refresh();
    }

    /**
     * Registers or verifies a subscription plan payload on Cashfree when credentials are configured.
     */
    private function registerPlanOnGateway(ProductSubscriptionPlan $plan, Product $product, string $planId): bool
    {
        $this->lastPlanSyncError = null;

        if (! $this->hasCredentials() || config('services.cashfree.env') === 'testing') {
            $this->lastPlanSyncError = ! $this->hasCredentials()
                ? 'Cashfree credentials are not configured.'
                : null;

            return false;
        }

        try {
            $this->ensurePlan($plan->buildCashfreePlanPayload($product, null, $planId));

            return true;
        } catch (\Throwable $e) {
            $this->lastPlanSyncError = $e->getMessage();
            Log::warning('Cashfree product plan pre-sync deferred.', [
                'product_subscription_plan_id' => $plan->id,
                'product_id' => $product->id,
                'cashfree_plan_id' => $planId,
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * C1: Create Subscription Plan on Cashfree
     * POST /pg/plans
     */
    public function createPlan(array $data): array
    {
        $response = $this->client()->post($this->baseUrl().'/plans', $data);

        if (! $response->successful()) {
            Log::error('Cashfree createPlan failed', [
                'plan_id' => $data['plan_id'] ?? null,
                'status' => $response->status(),
                'message' => $response->json('message') ?? 'Gateway error',
            ]);
            throw new RuntimeException($response->json('message') ?? 'Failed to create plan on Cashfree.');
        }

        return $response->json();
    }

    /**
     * C2: Fetch Subscription Plan by ID
     * GET /pg/plans/{plan_id}
     */
    public function getPlan(string $planId, bool $logError = true): array
    {
        $response = $this->client()->get($this->baseUrl().'/plans/'.urlencode($planId));

        if (! $response->successful()) {
            if ($logError) {
                Log::error('Cashfree getPlan failed', [
                    'plan_id' => $planId,
                    'status' => $response->status(),
                    'response' => $response->json() ?: $response->body(),
                ]);
            }
            throw new RuntimeException($response->json('message') ?? 'Failed to fetch plan from Cashfree.');
        }

        return $response->json();
    }

    /**
     * C3: Create Subscription (Mandate / Recurring Session)
     * POST /pg/subscriptions
     */
    public function createSubscription(array $data): array
    {
        $response = $this->client()->post($this->baseUrl().'/subscriptions', $data);

        if (! $response->successful()) {
            Log::error('Cashfree createSubscription failed', [
                'subscription_id' => $data['subscription_id'] ?? null,
                'plan_id' => $data['plan_details']['plan_id'] ?? null,
                'status' => $response->status(),
                'message' => $response->json('message') ?? 'Gateway error',
            ]);
            throw new RuntimeException($response->json('message') ?? 'Failed to create subscription on Cashfree.');
        }

        return $response->json();
    }

    /**
     * C4: Fetch Subscription Status and Details
     * GET /pg/subscriptions/{subscription_id}
     */
    public function getSubscription(string $subscriptionId): array
    {
        $response = $this->client()->get($this->baseUrl().'/subscriptions/'.urlencode($subscriptionId));

        if (! $response->successful()) {
            Log::error('Cashfree getSubscription failed', [
                'subscription_id' => $subscriptionId,
                'status' => $response->status(),
                'response' => $response->json() ?: $response->body(),
            ]);
            throw new RuntimeException($response->json('message') ?? 'Failed to fetch subscription from Cashfree.');
        }

        return $response->json();
    }

    /**
     * C5: Manage Subscription (CANCEL, PAUSE, RESUME, CHANGE_PLAN)
     * POST /pg/subscriptions/{subscription_id}/manage
     */
    public function manageSubscription(string $subscriptionId, string $action, ?string $newPlanId = null): array
    {
        $normalizedAction = strtoupper($action);
        if ($normalizedAction === 'RESUME') {
            $normalizedAction = 'ACTIVATE';
        }
        $payload = ['action' => $normalizedAction];
        if ($newPlanId !== null && $normalizedAction === 'CHANGE_PLAN') {
            $payload['plan_id'] = $newPlanId;
        }

        $response = $this->client()->post(
            $this->baseUrl().'/subscriptions/'.urlencode($subscriptionId).'/manage',
            $payload
        );

        if (! $response->successful()) {
            Log::error('Cashfree manageSubscription failed', [
                'subscription_id' => $subscriptionId,
                'action' => $action,
                'status' => $response->status(),
                'response' => $response->json() ?: $response->body(),
            ]);
            throw new RuntimeException($response->json('message') ?? "Failed to {$action} subscription on Cashfree.");
        }

        return $response->json();
    }

    /**
     * C6: Fetch All Payments for a Subscription
     * GET /pg/subscriptions/{subscription_id}/payments
     */
    public function getSubscriptionPayments(string $subscriptionId): array
    {
        $response = $this->client()->get($this->baseUrl().'/subscriptions/'.urlencode($subscriptionId).'/payments');

        if (! $response->successful()) {
            Log::error('Cashfree getSubscriptionPayments failed', [
                'subscription_id' => $subscriptionId,
                'status' => $response->status(),
                'response' => $response->json() ?: $response->body(),
            ]);
            throw new RuntimeException($response->json('message') ?? 'Failed to fetch subscription payments.');
        }

        return $response->json();
    }

    /**
     * C7: Fetch Specific Payment Details
     * GET /pg/subscriptions/{subscription_id}/payments/{cf_payment_id}
     */
    public function getPayment(string $subscriptionId, string $cfPaymentId): array
    {
        $url = $this->baseUrl().'/subscriptions/'.urlencode($subscriptionId).'/payments/'.urlencode($cfPaymentId);
        $response = $this->client()->get($url);

        if (! $response->successful()) {
            Log::error('Cashfree getPayment failed', [
                'subscription_id' => $subscriptionId,
                'cf_payment_id' => $cfPaymentId,
                'status' => $response->status(),
                'response' => $response->json() ?: $response->body(),
            ]);
            throw new RuntimeException($response->json('message') ?? 'Failed to fetch payment details.');
        }

        return $response->json();
    }

    /**
     * Execute a synchronized pause, resume, or cancel transition across Cashfree,
     * Subscription, and DietSubscription so user and admin flows stay consistent.
     */
    public function transitionDietSubscription(
        ?Subscription $subscription,
        ?DietSubscription $dietSub,
        string $action,
        string $actor = 'user'
    ): void {
        $action = strtolower($action);
        [$cfAction, $dietStatus, $gwStatus] = match ($action) {
            'pause' => ['PAUSE', 'paused', 'PAUSED'],
            'resume' => ['ACTIVATE', 'active', 'ACTIVE'],
            'cancel' => ['CANCEL', 'cancelled', 'CANCELLED'],
            default => throw new RuntimeException("Unsupported subscription action: {$action}."),
        };

        $currentGwStatus = strtoupper(str_replace(' ', '_', (string) $subscription?->status));
        if ($action === 'resume') {
            if (in_array($currentGwStatus, ['CUSTOMER_PAUSED', 'CUSTOMER_CANCELLED'], true)) {
                $msg = $actor === 'admin'
                    ? 'This subscription was paused/cancelled by the customer from their UPI app. Under NPCI/RBI rules, only the customer can resume it from their payment app.'
                    : 'This subscription was paused/cancelled from your UPI app. Under NPCI/RBI rules, please resume or reactivate it directly from your UPI payment app.';
                throw new RuntimeException($msg);
            }

            if ($actor === 'admin' && $dietSub && strtolower((string) $dietSub->paused_by) === 'user') {
                throw new RuntimeException('This subscription was paused by the customer. Only the customer can resume it.');
            }
        }

        $subId = $subscription?->cashfree_subscription_id ?? $dietSub?->razorpay_order_id;
        if ($subId && str_starts_with($subId, 'sub_')) {
            try {
                $this->manageSubscription($subId, $cfAction);
            } catch (\Throwable $e) {
                if ($action === 'resume' && stripos($e->getMessage(), 'customer') !== false) {
                    $msg = $actor === 'admin'
                        ? 'This subscription was paused by the customer from their UPI app. Only the customer can resume it.'
                        : 'This subscription was paused from your UPI app. Please resume it directly from your payment app.';
                    throw new RuntimeException($msg, 0, $e);
                }

                throw new RuntimeException($e->getMessage(), 0, $e);
            }
        }

        $trackPausedBy = $dietSub
            && (array_key_exists('paused_by', $dietSub->getAttributes()) || DietSubscription::supportsPausedByColumn());

        if ($action === 'cancel') {
            $now = now();
            $subscription?->update([
                'cancel_at_period_end' => true,
                'cancelled_at' => $now,
                'status' => $gwStatus,
            ]);
            $dietUpdate = [
                'status' => $dietStatus,
                'cancelled_at' => $now,
            ];
            if ($trackPausedBy) {
                $dietUpdate['paused_by'] = null;
            }
            $dietSub?->update($dietUpdate);

            return;
        }

        $subscription?->update(['status' => $gwStatus]);
        $dietUpdate = ['status' => $dietStatus];
        if ($trackPausedBy) {
            $dietUpdate['paused_by'] = $action === 'pause' ? $actor : null;
        }
        $dietSub?->update($dietUpdate);
    }

    public function webhookTimestampIsValid(?string $timestamp, int $toleranceSeconds = 300): bool
    {
        if (! $timestamp || ! is_numeric($timestamp)) {
            return false;
        }

        $numeric = (float) $timestamp;
        $epochSeconds = $numeric > 9999999999 ? (int) floor($numeric / 1000) : (int) $numeric;

        return abs(time() - $epochSeconds) <= $toleranceSeconds;
    }

    /**
     * Verify Cashfree Webhook Signature (HMAC-SHA256)
     */
    public function verifyWebhookSignature(string $rawPayload, ?string $signature, ?string $timestamp): bool
    {
        if (empty($signature) || empty($timestamp) || empty($this->secretKey)) {
            return false;
        }

        $expectedSignature = base64_encode(hash_hmac('sha256', $timestamp.$rawPayload, $this->secretKey, true));

        return hash_equals($expectedSignature, $signature);
    }
}
