<?php

namespace App\Services\Checkout;

use App\Mail\OrderPlacedAdminMail;
use App\Mail\OrderPlacedCustomerMail;
use App\Models\Cart;
use App\Models\CoinTransaction;
use App\Models\Coupon;
use App\Models\CouponUsage;
use App\Models\CustomerAddress;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\NewOrderNotification;
use App\Services\Checkout\CodOtpService;
use App\Services\Ecommerce\InvoiceNumberService;
use App\Services\PricingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class OrderPlacementService
{
    private readonly InvoiceNumberService $invoiceNumberService;
    private readonly CodOtpService $codOtpService;

    public function __construct(
        private readonly CheckoutSummaryService $checkoutSummaryService,
        private readonly PricingService $pricingService,
        ?InvoiceNumberService $invoiceNumberService = null,
        ?CodOtpService $codOtpService = null
    ) {
        $this->invoiceNumberService = $invoiceNumberService ?? new InvoiceNumberService();
        $this->codOtpService = $codOtpService ?? app(CodOtpService::class);
    }

    public function place(User $user, array $validated, ?callable $paymentCallback = null): array
    {
        $address = CustomerAddress::where('user_id', $user->id)->findOrFail($validated['address_id']);
        $coupon = $this->checkoutSummaryService->resolveCoupon($validated['coupon_code'] ?? null, $user->id);
        $checkoutToken = trim((string) ($validated['checkout_token'] ?? '')) ?: (string) Str::uuid();

        $existingOrder = Order::where('user_id', $user->id)
            ->where('checkout_token', $checkoutToken)
            ->first();

        if ($existingOrder) {
            return [
                'message' => 'Order already placed for this checkout request.',
                'order' => $existingOrder->load(['items', 'payments', 'statusHistories']),
            ];
        }

        if (($validated['payment_method'] ?? null) === 'cod') {
            $this->codOtpService->verifyOtp($user, $validated['cod_otp'] ?? null, (int) $address->id);
        }

        $order = DB::transaction(function () use ($user, $address, $coupon, $validated, $checkoutToken, $paymentCallback) {
            if ($coupon) {
                $coupon = Coupon::query()->whereKey($coupon->id)->lockForUpdate()->firstOrFail();
            }

            $cart = $this->resolveUserCart($user)
                ->load(['items.product.taxRate', 'items.product.primaryImage', 'items.product.images', 'items.productVariant']);

            abort_if($cart->items->isEmpty(), 422, 'Cart is empty.');

            // Always use the user's full balance — PricingService caps it to the allowed % automatically.
            $coinsToRedeem = (int) $user->coins_balance;

            $pricing = $this->pricingService->calculate($cart->items, $coupon, $coinsToRedeem, $address->state);
            // R9/R10: COD fee on COD orders; online-switch discount when COD was selected first in this checkout.
            $pricing = $this->pricingService->applyPaymentMethodAdjustments(
                $pricing,
                $validated['payment_method'] ?? null,
                (bool) session()->get(CheckoutSummaryService::COD_SELECTED_SESSION_KEY, false)
            );
            $this->validateCouponRules($coupon, (float) $pricing['subtotal'], $user->id);
            $this->validateInventory($cart);

            $order = $this->createOrder($user, $address, $coupon, $pricing, $validated, $checkoutToken);
            $this->recordRedeemedCoins($order, $user);
            $this->createOrderItems($order, $pricing['line_items']);
            $this->createPayment($order);
            $this->recordCouponUsage($order, $coupon, $user);
            $this->recordStatusHistory($order, $user);

            if ($paymentCallback) {
                $paymentCallback($order);
            }

            $cart->items()->delete();

            return $order->load(['items', 'payments', 'statusHistories']);
        });

        // R10: the "customer picked COD first" flag only lives for one checkout.
        session()->forget(CheckoutSummaryService::COD_SELECTED_SESSION_KEY);

        $this->sendOrderMails($order);
        $this->notifyAdmins($order);

        return [
            'message' => 'Order placed successfully.',
            'order' => $order,
        ];
    }

    private function resolveUserCart(User $user): Cart
    {
        return Cart::firstOrCreate(
            ['user_id' => $user->id],
            ['currency' => 'INR']
        );
    }

    private function validateCouponRules(?Coupon $coupon, float $subtotal, int $userId): void
    {
        if (! $coupon) {
            return;
        }

        $this->checkoutSummaryService->assertCouponMinimum($coupon, $subtotal);

        if ($coupon->usage_limit !== null && $coupon->used_count >= $coupon->usage_limit) {
            abort(422, 'Coupon usage limit reached.');
        }

        $userUsageCount = CouponUsage::where('coupon_id', $coupon->id)->where('user_id', $userId)->count();
        if ($coupon->usage_limit_per_user !== null && $userUsageCount >= $coupon->usage_limit_per_user) {
            abort(422, 'Coupon usage limit reached for this user.');
        }
    }

    private function validateInventory(Cart $cart): void
    {
        $cart->loadMissing('items.product.comboItems.childVariant');
        $batchService = app(\App\Services\InventoryBatchService::class);
        $skuDemands = [];

        foreach ($cart->items as $item) {
            $product = $item->product;
            if ($product && $product->is_combo && $product->comboItems->isNotEmpty()) {
                foreach ($product->comboItems as $comboItem) {
                    $childVariant = $comboItem->childVariant;
                    if (! $childVariant) {
                        continue;
                    }
                    $key = $childVariant->product_id.':'.$childVariant->id;
                    if (! isset($skuDemands[$key])) {
                        $skuDemands[$key] = [
                            'product_id' => (int) $childVariant->product_id,
                            'variant_id' => (int) $childVariant->id,
                            'qty' => 0,
                            'message' => "Item '{$childVariant->name}' in combo '{$product->name}' is out of stock.",
                        ];
                    }
                    $skuDemands[$key]['qty'] += max(1, (int) $comboItem->quantity) * (int) $item->quantity;
                }

                continue;
            }

            $key = $item->product_id.':'.($item->product_variant_id ?? 'base');
            if (! isset($skuDemands[$key])) {
                $skuDemands[$key] = [
                    'product_id' => (int) $item->product_id,
                    'variant_id' => $item->product_variant_id ? (int) $item->product_variant_id : null,
                    'qty' => 0,
                    'message' => 'Some cart items are out of stock.',
                ];
            }
            $skuDemands[$key]['qty'] += (int) $item->quantity;
        }

        foreach ($skuDemands as $demand) {
            $variantId = $demand['variant_id'];
            $inventory = Inventory::query()
                ->lockForUpdate()
                ->where('product_id', $demand['product_id'])
                ->when($variantId !== null, fn ($q) => $q->where('product_variant_id', $variantId), fn ($q) => $q->whereNull('product_variant_id'))
                ->first();

            if (! $inventory && $variantId !== null) {
                $inventory = Inventory::query()
                    ->lockForUpdate()
                    ->where('product_id', $demand['product_id'])
                    ->whereNull('product_variant_id')
                    ->first();
                $variantId = null;
            }

            if ($inventory && $inventory->track_stock) {
                if ($inventory->is_batch_tracked) {
                    $available = max(
                        0,
                        $batchService->recalculateSellableStock($demand['product_id'], $variantId) - (int) $inventory->reserved_qty
                    );
                } else {
                    $available = max(0, (int) $inventory->stock_qty - (int) $inventory->reserved_qty);
                }

                abort_if($available < $demand['qty'], 422, $demand['message']);
            }
        }
    }

    private function createOrder(User $user, CustomerAddress $address, ?Coupon $coupon, array $pricing, array $validated, string $checkoutToken): Order
    {
        return Order::create([
            'order_number' => $this->generateOrderNumber(),
            'invoice_number' => $this->invoiceNumberService->generateNextInvoiceNumber(),
            'checkout_token' => $checkoutToken,
            'user_id' => $user->id,
            'coupon_id' => $coupon?->id,
            'coupon_code' => $coupon?->code,
            'status' => 'pending',
            'fulfillment_status' => 'unfulfilled',
            'payment_status' => 'pending',
            'payment_method' => $validated['payment_method'],
            'currency' => 'INR',
            'customer_name' => $address->full_name,
            'customer_email' => ($validated['customer_email'] ?? null) ?: ($address->email ?: $user->email),
            'customer_phone' => $address->phone,
            'customer_gstin' => $validated['customer_gstin'] ?? null,
            'shipping_name' => $address->full_name,
            'shipping_phone' => $address->phone,
            'shipping_address_line_1' => $address->address_line_1,
            'shipping_address_line_2' => $address->address_line_2,
            'shipping_landmark' => $address->landmark,
            'shipping_city' => $address->city,
            'shipping_state' => $address->state,
            'shipping_postal_code' => $address->postal_code,
            'shipping_country' => $address->country,
            'subtotal' => $pricing['subtotal'],
            'tax_total' => $pricing['tax_total'],
            'gst_total' => $pricing['gst_total'],
            'cgst_total' => $pricing['cgst_total'],
            'sgst_total' => $pricing['sgst_total'],
            'igst_total' => $pricing['igst_total'],
            'discount_total' => $pricing['discount_total'],
            'coins_redeemed' => $pricing['coins_redeemed'],
            'coin_discount' => $pricing['coin_discount'],
            'shipping_total' => $pricing['shipping_total'],
            'grand_total' => $pricing['grand_total'],
            'customer_note' => $validated['customer_note'] ?? null,
            'placed_at' => now(),
            'cod_verified_at' => ($validated['payment_method'] ?? null) === 'cod' ? now() : null,
            'pricing_snapshot' => [
                'line_items' => $pricing['line_items'],
                'coupon' => $coupon?->only(['id', 'code', 'discount_type', 'discount_value']),
                'coins_earned' => $pricing['total_coins_earned'],
                // R9/R10: stored in the snapshot (no orders columns). Read with data_get(..., 0) for old orders.
                'cod_fee' => (float) ($pricing['cod_fee'] ?? 0),
                'cod_fee_tax' => (float) ($pricing['cod_fee_tax'] ?? 0),
                'online_switch_discount' => (float) ($pricing['online_switch_discount'] ?? 0),
            ],
        ]);
    }

    private function recordRedeemedCoins(Order $order, User $user): void
    {
        if ($order->coins_redeemed > 0) {
            // R6: spends Available coins only, oldest first.
            app(\App\Services\Loyalty\CoinLedgerService::class)->spend($user, (int) $order->coins_redeemed, $order);
        }
    }

    private function createOrderItems(Order $order, array $lineItems): void
    {
        foreach ($lineItems as $lineItem) {
            $cartItem = $lineItem['cart_item'];
            $product = $cartItem->product;
            $variant = $cartItem->productVariant;

            $order->items()->create([
                'product_id' => $product->id,
                'product_variant_id' => $variant?->id,
                'product_name' => $variant ? "{$product->name} - {$variant->name}" : $product->name,
                'sku' => $variant?->sku ?? $product->sku,
                'quantity' => $lineItem['quantity'],
                'unit_price' => $lineItem['unit_price'],
                'tax_percent' => $lineItem['tax_percent'],
                'tax_code' => $lineItem['tax_code'],
                'tax_amount' => $lineItem['tax_amount'],
                'gst_amount' => $lineItem['tax_amount'],
                'discount_amount' => 0,
                'line_total' => $lineItem['unit_price'] * $lineItem['quantity'],
                'item_snapshot' => [
                    'product_slug' => $product->slug,
                    'variant_name' => $variant?->name,
                    'variant_attributes' => $variant?->attributes,
                    'hsn_code' => $product->hsn_code,
                ],
            ]);
        }
    }

    private function createPayment(Order $order): void
    {
        $provider = in_array($order->payment_method, ['cashfree', 'razorpay'], true) ? $order->payment_method : 'cod';

        Payment::create([
            'order_id' => $order->id,
            'provider' => $provider,
            'transaction_type' => 'capture',
            'status' => in_array($provider, ['cashfree', 'razorpay'], true) ? 'initiated' : 'pending',
            'currency' => 'INR',
            'amount' => $order->grand_total,
            'notes' => $provider === 'cod' ? 'Cash on Delivery' : ucfirst($provider).' payment initiated',
        ]);
    }

    private function recordCouponUsage(Order $order, ?Coupon $coupon, User $user): void
    {
        if (! $coupon) {
            return;
        }

        $coupon->increment('used_count');
        CouponUsage::create([
            'coupon_id' => $coupon->id,
            'user_id' => $user->id,
            'order_id' => $order->id,
        ]);
    }

    private function recordStatusHistory(Order $order, User $user): void
    {
        $note = $order->payment_method === 'cod'
            ? 'Order placed by customer via Cash on Delivery (OTP verified).'
            : 'Order placed by customer.';

        $order->statusHistories()->create([
            'from_status' => null,
            'to_status' => 'pending',
            'from_fulfillment_status' => null,
            'to_fulfillment_status' => 'unfulfilled',
            'updated_by' => $user->id,
            'note' => $note,
        ]);
    }

    private function generateOrderNumber(): string
    {
        return 'NB'.now()->format('Ymd').strtoupper(Str::random(6));
    }

    private function sendOrderMails(Order $order): void
    {
        if ($order->customer_email) {
            Mail::to($order->customer_email)->queue(new OrderPlacedCustomerMail($order));
        }

        $adminEmails = User::where('role', 'admin')
            ->whereNotNull('email')
            ->pluck('email')
            ->all();

        foreach ($adminEmails as $adminEmail) {
            Mail::to($adminEmail)->queue(new OrderPlacedAdminMail($order));
        }
    }

    private function notifyAdmins(Order $order): void
    {
        $admins = User::where('role', 'admin')->get();
        if ($admins->isNotEmpty()) {
            Notification::send($admins, new NewOrderNotification($order));
        }
    }
}
