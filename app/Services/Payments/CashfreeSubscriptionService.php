<?php

namespace App\Services\Payments;

use App\Models\Product;
use App\Models\ProductSubscriptionPlan;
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
            return $this->getPlan($planId);
        } catch (\Throwable) {
            try {
                return $this->createPlan($planPayload);
            } catch (\Throwable $createException) {
                // Retry GET once in case concurrent save registered the same plan_id first.
                try {
                    return $this->getPlan($planId);
                } catch (\Throwable) {
                    throw $createException;
                }
            }
        }
    }

    /**
     * Pre-registers a ProductSubscriptionPlan on Cashfree and stores its cashfree_plan_id.
     */
    public function syncProductPlan(ProductSubscriptionPlan $plan, ?Product $product = null): ProductSubscriptionPlan
    {
        $product = $product ?: $plan->product()->with('taxRate')->first();
        if (! $product) {
            return $plan;
        }

        $product->loadMissing('taxRate');
        $isProductScoped = $plan->product_id !== null;
        $planId = ($isProductScoped && $plan->cashfree_plan_id)
            ? $plan->cashfree_plan_id
            : $plan->expectedCashfreePlanId($product);

        if ($isProductScoped && $plan->cashfree_plan_id !== $planId) {
            $plan->forceFill(['cashfree_plan_id' => $planId])->save();
        }

        if (! $this->hasCredentials() || config('services.cashfree.env') === 'testing') {
            return $plan;
        }

        try {
            $this->ensurePlan($plan->buildCashfreePlanPayload($product));
            if ($isProductScoped) {
                $plan->forceFill(['cashfree_plan_synced_at' => now()])->save();
            }
        } catch (\Throwable $e) {
            Log::warning('Cashfree product plan pre-sync deferred.', [
                'product_subscription_plan_id' => $plan->id,
                'cashfree_plan_id' => $planId,
                'message' => $e->getMessage(),
            ]);
        }

        return $plan->refresh();
    }

    /**
     * C1: Create Subscription Plan on Cashfree
     * POST /pg/plans
     */
    public function createPlan(array $data): array
    {
        $response = $this->client()->post($this->baseUrl() . '/plans', $data);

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
    public function getPlan(string $planId): array
    {
        $response = $this->client()->get($this->baseUrl() . '/plans/' . urlencode($planId));

        if (! $response->successful()) {
            Log::error('Cashfree getPlan failed', [
                'plan_id' => $planId,
                'status' => $response->status(),
                'response' => $response->json() ?: $response->body(),
            ]);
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
        $response = $this->client()->post($this->baseUrl() . '/subscriptions', $data);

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
        $response = $this->client()->get($this->baseUrl() . '/subscriptions/' . urlencode($subscriptionId));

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
            $this->baseUrl() . '/subscriptions/' . urlencode($subscriptionId) . '/manage',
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
        $response = $this->client()->get($this->baseUrl() . '/subscriptions/' . urlencode($subscriptionId) . '/payments');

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
        $url = $this->baseUrl() . '/subscriptions/' . urlencode($subscriptionId) . '/payments/' . urlencode($cfPaymentId);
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

        $expectedSignature = base64_encode(hash_hmac('sha256', $timestamp . $rawPayload, $this->secretKey, true));

        return hash_equals($expectedSignature, $signature);
    }
}
