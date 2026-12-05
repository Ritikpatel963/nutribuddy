<?php

namespace App\Services\Storefront;

use App\Models\Cart;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\PricingService;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CartService
{
    public function __construct(
        private readonly ?StockService $stockService = null
    ) {}

    private function stock(): StockService
    {
        return $this->stockService ?? app(StockService::class);
    }

    public function contents(Request $request, PricingService $pricingService): array
    {
        $cart = $this->resolveUserCart($request);
        $this->assignDefaultVariantsToLegacyRows($cart);
        $this->consolidateCartProductRows($cart);
        $cart->load([
            'items.product.taxRate',
            'items.product.primaryImage',
            'items.product.images',
            'items.product.inventory',
            'items.product.comboItems.childVariant.inventory',
            'items.productVariant.inventory',
        ]);
        $pricing = $pricingService->calculate($cart->items);

        $cart->items->each(function ($item) {
            $item->available_stock = $item->product
                ? $this->stock()->availableQuantityForProduct($item->product, $item->productVariant)
                : null;
        });

        return compact('cart', 'pricing');
    }

    public function addItem(Request $request, array $validated): Cart
    {
        $product = Product::where('is_active', true)->findOrFail($validated['product_id']);
        $variantId = $validated['product_variant_id'] ?? null;

        if ($variantId) {
            ProductVariant::where('product_id', $product->id)
                ->where('is_active', true)
                ->findOrFail($variantId);
        }

        return DB::transaction(function () use ($request, $product, $variantId, $validated) {
            $cart = $this->resolveUserCart($request);
            Cart::whereKey($cart->id)->lockForUpdate()->first();
            $matchingItems = $cart->items()
                ->where('product_id', $product->id)
                ->when($variantId, fn ($q) => $q->where('product_variant_id', $variantId), fn ($q) => $q->whereNull('product_variant_id'))
                ->lockForUpdate()
                ->orderBy('id')
                ->get();
            $item = $matchingItems->first();
            $quantity = (int) $validated['quantity'];

            if ($item) {
                $newQuantity = (int) $matchingItems->sum('quantity') + $quantity;
                $this->assertCartInventoryWithChange($cart, $item->id, $product->id, $variantId, $newQuantity);
                $item->update(['product_variant_id' => $variantId, 'quantity' => $newQuantity]);
                $duplicateIds = $matchingItems->where('id', '!=', $item->id)->pluck('id');
                if ($duplicateIds->isNotEmpty()) {
                    $cart->items()->whereIn('id', $duplicateIds)->delete();
                }
            } else {
                $this->assertCartInventoryWithChange($cart, null, $product->id, $variantId, $quantity);
                $cart->items()->create([
                    'product_id' => $product->id,
                    'product_variant_id' => $variantId,
                    'quantity' => $quantity,
                ]);
            }

            return $cart;
        }, 3);
    }

    public function updateItem(Request $request, int $itemId, int $quantity): Cart
    {
        return DB::transaction(function () use ($request, $itemId, $quantity) {
            $cart = $this->resolveUserCart($request);
            Cart::whereKey($cart->id)->lockForUpdate()->first();
            $item = $cart->items()->lockForUpdate()->findOrFail($itemId);
            $this->assertCartInventoryWithChange($cart, $item->id, $item->product_id, $item->product_variant_id, $quantity);
            $item->update(['quantity' => $quantity]);

            return $cart;
        }, 3);
    }

    public function removeItem(Request $request, int $itemId): Cart
    {
        return DB::transaction(function () use ($request, $itemId) {
            $cart = $this->resolveUserCart($request);
            Cart::whereKey($cart->id)->lockForUpdate()->first();
            $cart->items()->lockForUpdate()->findOrFail($itemId)->delete();

            return $cart;
        }, 3);
    }

    public function response(Cart $cart, PricingService $pricingService, string $message): array
    {
        $cart->load(['items.product.taxRate', 'items.product.primaryImage', 'items.product.images', 'items.productVariant']);

        return [
            'message' => $message,
            'cart' => $cart,
            'pricing' => $pricingService->calculate($cart->items),
            'cart_count' => (int) $cart->items->sum('quantity'),
        ];
    }

    private function resolveUserCart(Request $request): Cart
    {
        return Cart::firstOrCreate(['user_id' => $request->user()->id], ['currency' => 'INR']);
    }

    private function consolidateCartProductRows(Cart $cart): void
    {
        $cart->loadMissing('items');
        $cart->items
            ->groupBy(fn ($item) => $item->product_id . '::' . ($item->product_variant_id ?: 'base'))
            ->filter(fn ($items) => $items->count() > 1)
            ->each(function ($items) use ($cart) {
                $primary = $items->sortBy('id')->first();
                $variantId = $items->first(fn ($item) => $item->product_variant_id)?->product_variant_id;
                $primary->update([
                    'product_variant_id' => $primary->product_variant_id ?: $variantId,
                    'quantity' => (int) $items->sum('quantity'),
                ]);
                $cart->items()->whereIn('id', $items->where('id', '!=', $primary->id)->pluck('id'))->delete();
            });
        $cart->unsetRelation('items');
    }

    private function assignDefaultVariantsToLegacyRows(Cart $cart): void
    {
        $legacyItems = $cart->items()->whereNull('product_variant_id')->with('product.variants')->get();
        foreach ($legacyItems as $item) {
            if (! $item->product?->is_variant_enabled) {
                continue;
            }
            $variant = $item->product->variants->where('is_active', true)->sortBy([
                ['is_default', 'desc'], ['position', 'asc'], ['id', 'asc'],
            ])->first();
            if (! $variant) {
                continue;
            }
            $existing = $cart->items()->where('product_id', $item->product_id)
                ->where('product_variant_id', $variant->id)->first();
            if ($existing) {
                $existing->increment('quantity', (int) $item->quantity);
                $item->delete();
                continue;
            }
            $item->update(['product_variant_id' => $variant->id]);
        }
        $cart->unsetRelation('items');
    }

    /**
     * Validates aggregated inventory demand across all cart items (expanding virtual combos cleanly).
     */
    private function assertCartInventoryWithChange(
        Cart $cart,
        ?int $replacingItemId,
        int $productId,
        ?int $variantId,
        int $targetQuantity
    ): void {
        $cart->loadMissing('items.product.comboItems.childVariant');

        $skuDemands = [];
        $accumulateSku = function (int $pId, ?int $vId, int $qty, string $label) use (&$skuDemands): void {
            $key = $pId.':'.($vId ?? 'base');
            if (! isset($skuDemands[$key])) {
                $skuDemands[$key] = ['product_id' => $pId, 'variant_id' => $vId, 'qty' => 0, 'label' => $label];
            }
            $skuDemands[$key]['qty'] += $qty;
        };

        $collectLine = function (int $pId, ?int $vId, int $qty) use ($accumulateSku): void {
            $product = Product::with('comboItems.childVariant')->find($pId);
            if ($product && $product->is_combo && $product->comboItems->isNotEmpty()) {
                foreach ($product->comboItems as $comboItem) {
                    $childVariant = $comboItem->childVariant;
                    if (! $childVariant) {
                        continue;
                    }
                    $accumulateSku(
                        (int) $childVariant->product_id,
                        (int) $childVariant->id,
                        max(1, (int) $comboItem->quantity) * $qty,
                        "Item '{$childVariant->name}' in this combo does not have enough stock."
                    );
                }

                return;
            }

            $accumulateSku($pId, $vId, $qty, 'Requested quantity is not available in stock.');
        };

        foreach ($cart->items as $existingItem) {
            if ($replacingItemId !== null && (int) $existingItem->id === $replacingItemId) {
                continue;
            }
            $collectLine((int) $existingItem->product_id, $existingItem->product_variant_id ? (int) $existingItem->product_variant_id : null, (int) $existingItem->quantity);
        }

        $collectLine($productId, $variantId, $targetQuantity);

        foreach ($skuDemands as $demand) {
            $available = $this->stock()->availableQuantityForSku($demand['product_id'], $demand['variant_id']);
            if ($available !== null && $available < $demand['qty']) {
                abort(422, $demand['label']);
            }
        }
    }
}
