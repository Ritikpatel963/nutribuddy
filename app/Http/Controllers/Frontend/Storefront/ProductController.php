<?php

namespace App\Http\Controllers\Frontend\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductSubscriptionPlan;
use App\Services\Storefront\ProductReviewService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $perPage = min(max((int) $request->integer('per_page', 24), 12), 48);

        $catalogMeta = Cache::remember('storefront.product_catalog_meta.v3', now()->addMinutes(10), function () {
            $products = Product::query()
                ->where('is_active', true)
                ->with([
                    'category:id,name,slug,deleted_at',
                    'taxRate:id,rate,show_in_checkout',
                    'variants' => fn ($query) => $query
                        ->select(['id', 'product_id', 'price', 'compare_at_price', 'is_default', 'is_active', 'position'])
                        ->where('is_active', true)
                        ->orderBy('position')
                        ->orderBy('id'),
                ])
                ->select(['id', 'category_id', 'base_price', 'tax_rate_id', 'is_variant_enabled'])
                ->get();

            $categoryCounts = $products
                ->groupBy(fn ($item) => $item->category->slug ?? 'uncategorized')
                ->map(fn ($items, $slug) => [
                    'slug' => $slug,
                    'name' => $items->first()->category->name ?? 'Uncategorized',
                    'count' => $items->count(),
                ])
                ->sortBy('name')
                ->values();

            // Calculate prices using the same logic as cards: default variant price
            $prices = $products->map(function ($item) {
                if ($item->is_variant_enabled && $item->variants->isNotEmpty()) {
                    $variant = $item->variants->firstWhere('is_default', true) ?: $item->variants->first();

                    return (float) ($variant?->display_price ?? $item->display_price);
                }

                return (float) $item->display_price;
            });

            return [
                'categoryCounts' => $categoryCounts,
                'totalProducts' => $products->count(),
                'minPrice' => max(0, (int) floor($prices->min() ?? 0)),
                'maxPrice' => max(0, (int) ceil($prices->max() ?? 0)),
            ];
        });

        $type = strtolower(trim((string) ($request->input('type') ?: $request->input('tab') ?: 'all')));

        $productsQuery = Product::where('is_active', true)
            ->select([
                'id',
                'category_id',
                'tax_rate_id',
                'name',
                'slug',
                'sku',
                'short_description',
                'base_price',
                'compare_at_price',
                'shipping_price',
                'is_active',
                'is_combo',
                'combo_tagline',
                'combo_badge',
                'is_featured',
                'flavor',
                'pack_size',
                'age_group',
                'dosage',
                'card_image_path',
                'card_hover_image_path',
                'tags',
                'deleted_at',
                'is_variant_enabled',
            ]);

        if (in_array($type, ['combos', 'combo'], true)) {
            $productsQuery->where('is_combo', true);
        } elseif (in_array($type, ['individual', 'single'], true)) {
            $productsQuery->where(function ($q) {
                $q->where('is_combo', false)->orWhereNull('is_combo');
            });
        }

        $products = $productsQuery
            ->with([
                'primaryImage:id,product_id,image_path,is_primary',
                'category:id,name,slug,deleted_at',
                'images:id,product_id,image_path,is_primary,sort_order',
                'taxRate:id,rate,show_in_checkout',
                'inventory',
                'variants' => fn ($query) => $query
                    ->select(['id', 'product_id', 'name', 'sku', 'attributes', 'price', 'compare_at_price', 'is_default', 'is_active', 'position', 'image_path'])
                    ->where('is_active', true)
                    ->withLiveStock()
                    ->orderBy('position')
                    ->orderBy('id'),
                'comboItems.childVariant' => fn ($query) => $query->withLiveStock(),
                'comboItems.childVariant.product',
                'subscriptionPlans' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order'),
            ])
            ->withCount(['reviews' => fn ($query) => $query->where('is_active', true)])
            ->withAvg(['reviews' => fn ($query) => $query->where('is_active', true)], 'rating')
            ->orderByDesc('is_featured')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();

        return response()
            ->view('pages.all-products', [
                'products' => $products,
                'categoryCounts' => $catalogMeta['categoryCounts'],
                'totalProducts' => $catalogMeta['totalProducts'],
                'minPrice' => $catalogMeta['minPrice'],
                'maxPrice' => max($catalogMeta['minPrice'], $catalogMeta['maxPrice']),
            ]);
    }

    public function show($slug)
    {
        $product = Product::with([
            'category',
            'taxRate',
            'images',
            'inventory',
            'variants' => fn ($query) => $query->withLiveStock(),
            'variants.product.taxRate',
            'reviews.user',
            'ingredients' => fn ($query) => $query
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('id'),
            'ingredients.benefits',
            'ingredients.category',
            'comboItems.childVariant' => fn ($query) => $query->withLiveStock(),
            'comboItems.childVariant.product.primaryImage',
            'comboItems.childVariant.product.images',
            'subscriptionPlans' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('duration_months'),
            'subscriptionPlans.freeGiftVariant',
        ])
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        $relatedProducts = $this->relatedProductsQuery($product->id)
            ->where('category_id', $product->category_id)
            ->limit(8)
            ->get();

        if ($relatedProducts->count() < 8) {
            $fallbackProducts = $this->relatedProductsQuery($product->id)
                ->whereNotIn('id', $relatedProducts->pluck('id'))
                ->limit(8 - $relatedProducts->count())
                ->get();

            $relatedProducts = $relatedProducts->concat($fallbackProducts);
        }

        $familyProducts = Product::query()
            ->where('is_active', true)
            ->where(function ($query) {
                $query->where('is_combo', false)->orWhereNull('is_combo');
            })
            ->with([
                'primaryImage',
                'category',
                'images',
                'taxRate',
                'inventory',
                'variants' => fn ($query) => $query
                    ->where('is_active', true)
                    ->withLiveStock()
                    ->with('product.taxRate')
                    ->orderBy('position')
                    ->orderBy('id'),
                'subscriptionPlans' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('duration_months'),
            ])
            ->orderByDesc('is_featured')
            ->orderBy('id')
            ->get();

        if (! $product->is_combo) {
            $familyProducts = collect([$product])
                ->concat($familyProducts->where('id', '!=', $product->id))
                ->unique('id')
                ->values();
        }

        $familyComboProducts = Product::query()
            ->where('is_active', true)
            ->where('is_combo', true)
            ->with([
                'primaryImage',
                'category',
                'images',
                'taxRate',
                'variants' => fn ($query) => $query
                    ->where('is_active', true)
                    ->withLiveStock()
                    ->with('product.taxRate')
                    ->orderBy('position')
                    ->orderBy('id'),
                'comboItems.childVariant' => fn ($query) => $query->withLiveStock(),
                'comboItems.childVariant.product.primaryImage',
                'comboItems.childVariant.product.images',
                'subscriptionPlans' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('duration_months'),
            ])
            ->orderByDesc('is_featured')
            ->orderBy('id')
            ->get();

        $storewideSubscriptionPlans = ProductSubscriptionPlan::query()
            ->whereNull('product_id')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('duration_months')
            ->get();

        // Review box state: guest | not_purchased | already_reviewed | can_review
        $reviewState = 'guest';
        $userReview = null;
        if (auth()->check()) {
            $reviewService = app(ProductReviewService::class);
            $userReview = $reviewService->existingReview($product, (int) auth()->id());
            if ($userReview) {
                $reviewState = 'already_reviewed';
            } elseif ($reviewService->hasPurchased($product, (int) auth()->id())) {
                $reviewState = 'can_review';
            } else {
                $reviewState = 'not_purchased';
            }
        }

        return response()
            ->view('pages.product', compact(
                'product',
                'relatedProducts',
                'familyProducts',
                'familyComboProducts',
                'storewideSubscriptionPlans',
                'reviewState',
                'userReview'
            ));
    }

    private function relatedProductsQuery(int $excludeProductId)
    {
        return Product::query()
            ->where('id', '!=', $excludeProductId)
            ->where('is_active', true)
            ->with(['primaryImage', 'category', 'images', 'taxRate', 'variants.product.taxRate'])
            ->withLiveStock()
            ->withCount(['reviews' => fn ($query) => $query->where('is_active', true)])
            ->withAvg(['reviews' => fn ($query) => $query->where('is_active', true)], 'rating');
    }
}
