<?php

namespace App\Services\Subscriptions;

use App\Models\CustomerAddress;
use App\Models\Order;
use App\Models\ProductCashfreeSubscriptionPlan;
use App\Models\ProductSubscription;
use App\Models\ProductSubscriptionPlan;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\User;
use App\Services\Payments\CashfreeSubscriptionService;
use App\Services\PricingService;
use App\Services\ProductSubscriptionFulfillmentService;
use App\Services\StockService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Orchestrates product subscription AutoPay checkout, gateway sync, pause, resume, cancel, and renewal.
 */
class ProductSubscriptionService
{
    public function __construct(
        private readonly CashfreeSubscriptionService $cashfree,
        private readonly PricingService $pricingService,
        private readonly ProductSubscriptionFulfillmentService $fulfillmentService,
    ) {}

    /**
     * Resolves an active subscription plan and active product variant, enforcing product ownership when scoped.
     *
     * @return array{0: ProductSubscriptionPlan, 1: ProductVariant}
     */
    private function resolvePlanAndVariant(int $planId, int $variantId): array
    {
        $plan = ProductSubscriptionPlan::with(['product.taxRate', 'freeGiftVariant.product', 'freeGiftVariant.inventory'])
            ->where('is_active', true)
            ->findOrFail($planId);

        $variant = ProductVariant::with(['product.taxRate', 'product.images', 'inventory'])
            ->where('is_active', true)
            ->when($plan->product_id !== null, fn ($q) => $q->where('product_id', $plan->product_id))
            ->whereHas('product', fn ($q) => $q->where('is_active', true))
            ->findOrFail($variantId);

        return [$plan, $variant];
    }

    /**
     * Resolves an active plan for a variant when plan_id is omitted (e.g. storewide fallback or ?months=N).
     */
    public function resolveFallbackPlanIdForVariant(int $variantId, ?int $months = null): array
    {
        $variant = ProductVariant::with('product:id,slug,is_active')
            ->where('is_active', true)
            ->whereHas('product', fn ($q) => $q->where('is_active', true))
            ->findOrFail($variantId);

        $productPlans = ProductSubscriptionPlan::where('product_id', $variant->product_id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('duration_months')
            ->get();

        $pool = $productPlans->isNotEmpty()
            ? $productPlans
            : ProductSubscriptionPlan::whereNull('product_id')
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('duration_months')
                ->get();

        $matched = ($months && $months > 0)
            ? ($pool->firstWhere('duration_months', $months) ?? $pool->first())
            : $pool->first();

        return [
            'variant' => $variant,
            'plan_id' => $matched?->id,
        ];
    }

    /**
     * Loads and validates plan, variant, stock, addresses, and GST breakdown for checkout display.
     *
     * @return array<string, mixed>
     */
    public function prepareCheckout(User $user, int $planId, int $variantId, ?int $preferredAddressId = null): array
    {
        [$plan, $variant] = $this->resolvePlanAndVariant($planId, $variantId);

        $addresses = $user->customerAddresses()->orderByDesc('is_default_shipping')->latest('id')->get();
        $selectedAddress = $preferredAddressId
            ? $addresses->firstWhere('id', $preferredAddressId)
            : $addresses->first();

        $shippingState = $selectedAddress?->state;
        $product = $variant->product;
        $month1Pricing = $this->pricingService->calculateSubscriptionCharge($product, (float) $plan->month_1_price, $shippingState, false);
        $recurringPricing = $this->pricingService->calculateSubscriptionCharge($product, (float) $plan->recurring_price, $shippingState, false);

        $calculation = $plan->calculateTotal((float) ($variant->display_compare_price ?: $variant->display_price));

        $available = app(StockService::class)->availableQuantityForProduct($product, $variant);
        $inStock = $available === null || $available >= 1;

        return [
            'plan' => $plan,
            'variant' => $variant,
            'product' => $product,
            'user' => $user,
            'addresses' => $addresses,
            'selectedAddressId' => $selectedAddress?->id,
            'calculation' => $calculation,
            'month1Pricing' => $month1Pricing,
            'recurringPricing' => $recurringPricing,
            'storeState' => (string) Setting::get('store_state', 'Gujarat'),
            'inStock' => $inStock,
        ];
    }

    /**
     * Initiates a Cashfree AutoPay subscription reusing the pre-stored cashfree_plan_id.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function initiate(User $user, array $validated): array
    {
        [$plan, $variant] = $this->resolvePlanAndVariant(
            (int) $validated['plan_id'],
            (int) $validated['variant_id']
        );

        $product = $variant->product;

        [$subscription, $address, $month1Charge] = DB::transaction(function () use ($user, $plan, $variant, $product, $validated) {
            $stockService = app(StockService::class);
            if ($product->is_combo) {
                $available = $stockService->availableQuantityForProduct($product, $variant);
            } else {
                $available = $stockService->availableQuantityForSku((int) $product->id, (int) $variant->id, true);
            }

            if ($available !== null && $available < 1) {
                throw ValidationException::withMessages([
                    'variant_id' => ['Selected variant is currently out of stock for subscription.'],
                ]);
            }

            $billingAddress = $this->resolveOrCreateScopedAddress($user, $validated, 'billing', 'billing_address_id', true);
            $sameAsBilling = (bool) ($validated['shipping_same_as_billing'] ?? true);
            $address = $sameAsBilling
                ? $billingAddress
                : $this->resolveOrCreateScopedAddress($user, $validated, 'shipping', 'address_id', false);

            $user->syncNameFromInput($billingAddress->full_name ?: $address->full_name);

            // Persist optional real email if customer has none yet and provided a unique address.
            $suppliedEmail = trim((string) ($validated['customer_email'] ?? ''));
            if (! $user->email && $suppliedEmail !== '') {
                $exists = User::where('email', $suppliedEmail)->where('id', '!=', $user->id)->exists();
                if (! $exists) {
                    $user->forceFill(['email' => $suppliedEmail])->save();
                }
            }

            $toSnapshot = static fn (CustomerAddress $addr): array => [
                'name' => $addr->full_name ?: $user->name,
                'phone' => $addr->phone ?: $user->phone,
                'address_line_1' => $addr->address_line_1,
                'address_line_2' => $addr->address_line_2,
                'city' => $addr->city,
                'state' => $addr->state,
                'postal_code' => $addr->postal_code,
                'country' => $addr->country ?? 'India',
            ];

            $addressSnapshot = $toSnapshot($address);
            $billingSnapshot = $toSnapshot($billingAddress);

            $subRef = 'PSUB_'.strtoupper(Str::random(12));
            $month1Pricing = $this->pricingService->calculateSubscriptionCharge(
                $product,
                (float) $plan->month_1_price,
                $address->state,
                false
            );

            $subscription = ProductSubscription::create([
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'product_id' => $variant->product_id,
                'variant_id' => $variant->id,
                'address_id' => $address->id,
                'billing_address_id' => $billingAddress->id,
                'shipping_address' => $addressSnapshot,
                'billing_same_as_shipping' => $sameAsBilling && (int) $billingAddress->id === (int) $address->id,
                'billing_address' => $billingSnapshot,
                'cf_sub_reference' => $subRef,
                'cashfree_plan_id' => $plan->cashfree_plan_id ?: $plan->expectedCashfreePlanId(),
                'status' => 'PENDING',
                'cycles_completed' => 0,
                'max_cycles' => $plan->duration_months,
                'month_1_price' => $plan->month_1_price,
                'recurring_price' => $plan->recurring_price,
                'next_billing_at' => now(),
            ]);

            return [$subscription, $address, $month1Pricing];
        });

        // Reuse pre-stored Cashfree plan ID (custom product plan or per-product cached storewide default plan).
        if ($plan->product_id !== null) {
            if (empty($plan->cashfree_plan_id) || empty($plan->cashfree_plan_synced_at)) {
                $plan = $this->cashfree->syncProductPlan($plan, $product);
            }
            $cashfreePlanId = $plan->cashfree_plan_id ?: $plan->expectedCashfreePlanId($product);
        } else {
            $defaultMapping = ProductCashfreeSubscriptionPlan::where('product_id', $product->id)
                ->where('plan_id', $plan->id)
                ->first();

            if (! $defaultMapping || empty($defaultMapping->cashfree_plan_id) || empty($defaultMapping->cashfree_plan_synced_at)) {
                $defaultMapping = $this->cashfree->syncDefaultPlanForProduct($plan, $product);
            }
            $cashfreePlanId = $defaultMapping->cashfree_plan_id ?: $plan->expectedCashfreePlanId($product);
        }
        $subscription->forceFill(['cashfree_plan_id' => $cashfreePlanId])->save();

        $subscriptionSessionId = null;
        $paymentSessionId = null;
        $authUrl = null;
        $allowSimulated = app()->environment('testing')
            && app()->runningUnitTests()
            && (! $this->cashfree->hasCredentials() || config('services.cashfree.env') === 'testing');

        if ($this->cashfree->hasCredentials() && config('services.cashfree.env') !== 'testing') {
            $customerPhone = $this->sanitizePhone((string) ($address->phone ?: $user->phone ?: '9999999999'));
            $customerEmail = $user->email ?: trim((string) ($validated['customer_email'] ?? ''));

            $customerDetails = array_filter([
                'customer_id' => 'user_'.$user->id,
                'customer_name' => $address->full_name ?: ($user->name ?: 'Customer'),
                'customer_email' => $customerEmail !== '' ? $customerEmail : null,
                'customer_phone' => $customerPhone,
            ], fn ($v) => $v !== null && $v !== '');

            $firstChargeAt = now('Asia/Kolkata')->addMonth()->format('Y-m-d\TH:i:sP');
            $cfPayload = [
                'subscription_id' => $subscription->cf_sub_reference,
                'plan_details' => [
                    'plan_id' => $cashfreePlanId,
                ],
                'customer_details' => $customerDetails,
                'authorization_details' => [
                    'authorization_amount' => (float) $month1Charge['grand_total'],
                    'authorization_amount_refund' => false,
                ],
                'subscription_first_charge_time' => $firstChargeAt,
                'subscription_meta' => [
                    'return_url' => route('subscribe.return').'?sub_ref='.$subscription->cf_sub_reference,
                    'notify_url' => route('webhooks.cashfree.product-subscription'),
                    'notification_details' => [
                        'notification_modes' => $customerEmail !== '' ? ['EMAIL', 'SMS'] : ['SMS'],
                    ],
                ],
                'subscription_note' => mb_substr("{$product->name} ({$plan->duration_months} Months AutoPay)", 0, 120),
                'subscription_tags' => [
                    'user_id' => (string) $user->id,
                    'plan_id' => (string) $plan->id,
                    'variant_id' => (string) $variant->id,
                    'subscription_id' => (string) $subscription->id,
                ],
            ];

            try {
                $cfResponse = $this->cashfree->createSubscription($cfPayload);
                $subscriptionSessionId = $cfResponse['subscription_session_id'] ?? $cfResponse['subs_session_id'] ?? null;
                $paymentSessionId = $cfResponse['payment_session_id'] ?? null;
                $authUrl = $cfResponse['authorisation_details']['authorization_url'] ?? ($cfResponse['auth_url'] ?? null);

                $subscription->update([
                    'cashfree_subscription_id' => $cfResponse['subscription_id'] ?? $subscription->cf_sub_reference,
                    'subscription_session_id' => $subscriptionSessionId,
                    'auth_url' => $authUrl,
                ]);
            } catch (\Throwable $e) {
                if (! $allowSimulated) {
                    $subscription->update(['status' => 'FAILED']);
                    throw $e;
                }

                Log::warning('Local subscription gateway call fell back to simulation.', [
                    'subscription_id' => $subscription->id,
                    'message' => $e->getMessage(),
                ]);
            }
        } elseif (! $allowSimulated) {
            $subscription->update(['status' => 'FAILED']);
            throw new RuntimeException('Subscription payment gateway credentials are not configured.');
        }

        return [
            'status' => 'success',
            'subscription_id' => $subscription->id,
            'sub_ref' => $subscription->cf_sub_reference,
            'cashfree_plan_id' => $cashfreePlanId,
            'mode' => $this->cashfree->environment(),
            'subscription_session_id' => $subscriptionSessionId,
            'payment_session_id' => $paymentSessionId,
            'auth_url' => $authUrl,
            'redirect_url' => (! $subscriptionSessionId && $authUrl)
                ? $authUrl
                : ($allowSimulated ? route('subscribe.return', ['sub_ref' => $subscription->cf_sub_reference, 'simulated' => '1']) : null),
        ];
    }

    /**
     * Verifies gateway subscription status after customer AutoPay authorization redirect.
     *
     * @return array{subscription: ?ProductSubscription, status: string, message: string, fulfilledOrder: ?Order}
     */
    public function verifyReturn(User $user, string $subRef, bool $simulated = false): array
    {
        $subscription = ProductSubscription::with(['product.taxRate', 'variant', 'plan', 'orders'])
            ->where('cf_sub_reference', $subRef)
            ->where('user_id', $user->id)
            ->first();

        if (! $subscription) {
            return [
                'subscription' => null,
                'status' => 'NOT_FOUND',
                'message' => 'Subscription not found.',
                'fulfilledOrder' => null,
            ];
        }

        $fulfilledOrder = $subscription->orders()->where('subscription_cycle', 1)->first();

        if ($subscription->status === 'PENDING') {
            if ($simulated && app()->environment('testing') && app()->runningUnitTests()) {
                $month1Charge = $this->pricingService->calculateSubscriptionCharge(
                    $subscription->product,
                    (float) $subscription->month_1_price,
                    $subscription->shipping_address['state'] ?? null,
                    false
                );

                $fulfilledOrder = $this->fulfillmentService->fulfillCycle(
                    $subscription,
                    1,
                    (float) $month1Charge['grand_total'],
                    'SIMULATED_TEST'
                );
                $subscription->refresh();

                return [
                    'subscription' => $subscription,
                    'status' => $subscription->status,
                    'message' => 'Subscription activated and Cycle 1 order created.',
                    'fulfilledOrder' => $fulfilledOrder,
                ];
            }

            $subscription = $this->syncFromGateway($subscription);
            $fulfilledOrder = $subscription->orders()->where('subscription_cycle', 1)->first();
        }

        $message = match (strtoupper((string) $subscription->status)) {
            'ACTIVE', 'COMPLETED' => 'Your AutoPay mandate is active and your order has been confirmed.',
            'BANK_APPROVAL_PENDING', 'INITIALIZED' => 'Your mandate is authorized and awaiting bank confirmation. Your order & tax invoice will appear automatically once confirmed.',
            'CANCELLED', 'FAILED', 'EXPIRED' => 'Subscription mandate was not completed.',
            default => 'Subscription status updated.',
        };

        return [
            'subscription' => $subscription,
            'status' => strtoupper((string) $subscription->status),
            'message' => $message,
            'fulfilledOrder' => $fulfilledOrder,
        ];
    }

    /**
     * Identifies Cashfree nominal/refundable mandate verification debits (e.g. Rs 1 AUTH checks)
     * so they are never treated as full Month 1 subscription cycle payments.
     */
    public function isTokenAuthorizationOnlyPayment(
        ProductSubscription $subscription,
        float $amount,
        ?string $paymentType = null,
        mixed $authAmountRefund = null
    ): bool {
        if ($authAmountRefund === true || $authAmountRefund === 1 || $authAmountRefund === 'true' || $authAmountRefund === '1') {
            return true;
        }

        $expectedMonth1 = (float) ($subscription->month_1_price ?: 0);
        if ($expectedMonth1 < 20.0 || $amount <= 0) {
            return false;
        }

        $normalizedType = strtoupper(trim((string) $paymentType));
        $isAuthOrInitial = $normalizedType === 'AUTH' || ((int) $subscription->cycles_completed === 0 && $normalizedType === '');

        return $isAuthOrInitial && $amount < round($expectedMonth1 * 0.5, 2);
    }

    /**
     * Cashfree PG Subscriptions APIs (/pg/subscriptions/{subscription_id}*) expect the
     * merchant-defined `subscription_id` (`cf_sub_reference`, e.g. `PSUB_...`), whereas
     * older checkouts saved Cashfree's numeric `cf_subscription_id` in `cashfree_subscription_id`.
     *
     * @return list<string>
     */
    private function gatewaySubscriptionIdCandidates(ProductSubscription $subscription): array
    {
        $cfSubRef = trim((string) $subscription->cf_sub_reference);
        $storedId = trim((string) $subscription->cashfree_subscription_id);

        if ($storedId !== '' && ctype_digit($storedId) && $cfSubRef !== '') {
            return array_values(array_unique([$cfSubRef, $storedId]));
        }

        return array_values(array_unique(array_filter([$storedId, $cfSubRef], fn (string $v) => $v !== '')));
    }

    private function resolveGatewaySubscriptionId(ProductSubscription $subscription): ?string
    {
        return $this->gatewaySubscriptionIdCandidates($subscription)[0] ?? null;
    }

    /**
     * Synchronizes subscription state and any unfulfilled paid cycles from Cashfree.
     */
    public function syncFromGateway(ProductSubscription $subscription): ProductSubscription
    {
        $candidates = $this->gatewaySubscriptionIdCandidates($subscription);
        if ($candidates === [] || ! $this->cashfree->hasCredentials()) {
            return $subscription;
        }

        $cfData = null;
        $gatewaySubId = $candidates[0];
        $lastException = null;

        foreach ($candidates as $candidateId) {
            try {
                $cfData = $this->cashfree->getSubscription($candidateId);
                $gatewaySubId = (string) ($cfData['subscription_id'] ?? $candidateId);
                break;
            } catch (\Throwable $e) {
                $lastException = $e;
                $msg = strtolower($e->getMessage());
                if (! str_contains($msg, 'does not exist') && ! str_contains($msg, 'not found')) {
                    throw $e;
                }
            }
        }

        if ($cfData === null) {
            throw $lastException ?? new RuntimeException('Failed to fetch subscription from Cashfree.');
        }

        $cfStatus = $this->mapGatewayStatus((string) ($cfData['subscription_status'] ?? ''));

        $updates = [];
        if ($gatewaySubId !== '' && ($subscription->cashfree_subscription_id === null || ctype_digit((string) $subscription->cashfree_subscription_id))) {
            $updates['cashfree_subscription_id'] = $gatewaySubId;
        }
        if ($cfStatus !== '' && $cfStatus !== strtoupper((string) $subscription->status)) {
            $updates['status'] = $cfStatus;
        }
        if (! empty($cfData['next_schedule_date'])) {
            $updates['next_billing_at'] = $cfData['next_schedule_date'];
        }
        if (! empty($updates)) {
            $subscription->update($updates);
        }

        if (in_array($cfStatus, ['ACTIVE', 'COMPLETED'], true)) {
            $paymentsResponse = $this->cashfree->getSubscriptionPayments($gatewaySubId);
            $rawPayments = is_array($paymentsResponse)
                ? ($paymentsResponse['data'] ?? $paymentsResponse['payments'] ?? $paymentsResponse)
                : [];
            $payments = collect($rawPayments)
                ->filter(fn ($p) => is_array($p) && strtoupper((string) ($p['payment_status'] ?? $p['status'] ?? '')) === 'SUCCESS')
                ->sortBy(fn ($p) => (int) ($p['cycle'] ?? $p['payment_cycle'] ?? 1))
                ->values();

            foreach ($payments as $index => $paidPayment) {
                $cfPaymentId = (string) ($paidPayment['cf_payment_id'] ?? $paidPayment['payment_id'] ?? ('CF_SUB_'.($index + 1)));
                $defaultGross = $this->pricingService->calculateSubscriptionCharge(
                    $subscription->product,
                    ((int) $subscription->cycles_completed === 0 && $index === 0)
                        ? (float) $subscription->month_1_price
                        : (float) $subscription->recurring_price,
                    $subscription->shipping_address['state'] ?? null,
                    false
                )['grand_total'];
                $amount = (float) ($paidPayment['payment_amount'] ?? $paidPayment['amount'] ?? $defaultGross);
                $paymentType = isset($paidPayment['payment_type']) ? (string) $paidPayment['payment_type'] : null;
                $authAmountRefund = data_get($paidPayment, 'authorization_details.authorization_amount_refund');

                if ($this->isTokenAuthorizationOnlyPayment($subscription, $amount, $paymentType, $authAmountRefund)) {
                    Log::warning('Skipped Cashfree Rs 1/refundable token authorization payment during subscription sync.', [
                        'subscription_id' => $subscription->id,
                        'cf_sub_reference' => $subscription->cf_sub_reference,
                        'cf_payment_id' => $cfPaymentId,
                        'payment_type' => $paymentType,
                        'amount' => $amount,
                        'expected_month_1' => (float) $subscription->month_1_price,
                    ]);

                    continue;
                }

                $alreadyFulfilledThisPayment = \App\Models\Payment::query()
                    ->where('gateway_payment_id', $cfPaymentId)
                    ->whereHas('order', fn ($q) => $q->where('product_subscription_id', $subscription->id))
                    ->exists();
                if ($alreadyFulfilledThisPayment) {
                    continue;
                }

                $cycle = (int) ($paidPayment['cycle'] ?? $paidPayment['payment_cycle'] ?? ($index + 1));
                $cycleTaken = \App\Models\Order::query()
                    ->where('product_subscription_id', $subscription->id)
                    ->where('subscription_cycle', $cycle)
                    ->exists();
                if ($cycleTaken) {
                    $cycle = ((int) \App\Models\Order::query()
                        ->where('product_subscription_id', $subscription->id)
                        ->max('subscription_cycle')) + 1;
                }

                if ($cycle > (int) $subscription->max_cycles) {
                    continue;
                }

                $this->fulfillmentService->fulfillCycle($subscription, $cycle, $amount, $cfPaymentId);
                $subscription->refresh();
            }
        }

        return $subscription->refresh();
    }

    public function pause(User $user, ProductSubscription $subscription, ?string $reason = null): ProductSubscription
    {
        abort_unless((int) $subscription->user_id === (int) $user->id, 403);
        if (! $subscription->canPause()) {
            throw new RuntimeException('Only active subscriptions with remaining cycles can be paused.');
        }

        $gatewaySubId = $this->resolveGatewaySubscriptionId($subscription);
        if ($gatewaySubId && $this->cashfree->hasCredentials() && config('services.cashfree.env') !== 'testing') {
            $this->cashfree->manageSubscription($gatewaySubId, 'PAUSE');
        }

        $subscription->update([
            'status' => 'PAUSED',
            'paused_at' => now(),
            'pause_reason' => $reason ? trim($reason) : null,
        ]);

        return $subscription->refresh();
    }

    public function resume(User $user, ProductSubscription $subscription): ProductSubscription
    {
        abort_unless((int) $subscription->user_id === (int) $user->id, 403);
        if (! $subscription->canResume()) {
            throw new RuntimeException('Only paused subscriptions with remaining cycles can be resumed.');
        }

        $gatewaySubId = $this->resolveGatewaySubscriptionId($subscription);
        if ($gatewaySubId && $this->cashfree->hasCredentials() && config('services.cashfree.env') !== 'testing') {
            $this->cashfree->manageSubscription($gatewaySubId, 'ACTIVATE');
        }

        $nextBilling = $subscription->next_billing_at && $subscription->next_billing_at->isFuture()
            ? $subscription->next_billing_at
            : now()->addMonth();

        $subscription->update([
            'status' => 'ACTIVE',
            'resumed_at' => now(),
            'next_billing_at' => $nextBilling,
        ]);

        return $subscription->refresh();
    }

    public function cancel(User $user, ProductSubscription $subscription, ?string $reason = null): ProductSubscription
    {
        abort_unless((int) $subscription->user_id === (int) $user->id, 403);
        if (! $subscription->canCancel()) {
            throw new RuntimeException('This subscription cannot be cancelled in its current state.');
        }

        $gatewaySubId = $this->resolveGatewaySubscriptionId($subscription);
        if ($gatewaySubId && $this->cashfree->hasCredentials() && config('services.cashfree.env') !== 'testing') {
            $this->cashfree->manageSubscription($gatewaySubId, 'CANCEL');
        }

        $subscription->update([
            'status' => 'CANCELLED',
            'cancelled_at' => now(),
            'next_billing_at' => null,
            'cancellation_reason' => $reason ? trim($reason) : null,
        ]);

        return $subscription->refresh();
    }

    /** @return array{plan_id: int, variant_id: int, address_id: ?int} */
    public function prepareRenewParams(User $user, ProductSubscription $subscription): array
    {
        abort_unless((int) $subscription->user_id === (int) $user->id, 403);
        if (! $subscription->canRenew()) {
            throw new RuntimeException('Active or paused subscriptions can be resumed directly instead of renewed.');
        }

        return [
            'plan_id' => (int) $subscription->plan_id,
            'variant_id' => (int) $subscription->variant_id,
            'address_id' => $subscription->address_id ? (int) $subscription->address_id : null,
        ];
    }

    public function mapGatewayStatus(string $status): string
    {
        return match (strtoupper(str_replace(' ', '_', trim($status)))) {
            'CUSTOMER_PAUSED' => 'PAUSED',
            'CUSTOMER_CANCELLED', 'TERMINATED' => 'CANCELLED',
            default => strtoupper(str_replace(' ', '_', trim($status))),
        };
    }

    /**
     * Resolves an existing CustomerAddress or persists a new scoped billing/shipping address.
     *
     * @param  array<string, mixed>  $validated
     */
    private function resolveOrCreateScopedAddress(
        User $user,
        array $validated,
        string $prefix,
        string $idKey,
        bool $isBilling
    ): CustomerAddress {
        if (! empty($validated[$idKey])) {
            return CustomerAddress::where('user_id', $user->id)
                ->findOrFail((int) $validated[$idKey]);
        }

        $hasAnyExisting = $user->customerAddresses()->exists();

        return CustomerAddress::create([
            'user_id' => $user->id,
            'full_name' => $validated[$prefix.'_name'],
            'phone' => $validated[$prefix.'_phone'],
            'address_line_1' => $validated[$prefix.'_address_line_1'],
            'address_line_2' => $validated[$prefix.'_address_line_2'] ?? null,
            'city' => $validated[$prefix.'_city'],
            'state' => $validated[$prefix.'_state'],
            'postal_code' => $validated[$prefix.'_postal_code'],
            'country' => 'India',
            'is_default_shipping' => ! $isBilling && ! $hasAnyExisting,
            'is_default_billing' => $isBilling && ! $hasAnyExisting,
        ]);
    }

    private function sanitizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?: '';
        if (strlen($digits) >= 10) {
            return substr($digits, -10);
        }

        return '9999999999';
    }
}
