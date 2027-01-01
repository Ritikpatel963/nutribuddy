<?php

namespace App\Services\Ecommerce;

use App\Models\Attribute;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductCashfreeSubscriptionPlan;
use App\Models\ProductComboItem;
use App\Models\ProductImage;
use App\Support\ImageOptimizer;
use App\Models\ProductSubscriptionPlan;
use App\Services\InventoryBatchService;
use App\Services\Payments\CashfreeSubscriptionService;
use App\Support\StorefrontCache;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProductManagementService
{
    public function __construct(
        private readonly ProductVariantSyncService $variants,
        private readonly ProductContentService $content
    ) {}

    public function store(Request $request, array $validated): RedirectResponse
    {

        $variations = $this->variants->normalizedVariations($validated['variations'] ?? []);
        $this->variants->validateVariationSkus($variations);
        $hasVariations = ! empty($variations);

        $validated['slug'] = $this->uniqueProductSlug($validated['name'], null, $validated['slug'] ?? null);
        $validated['sku'] = $this->variants->uniqueProductSku($validated['sku'] ?? null, $validated['name']);
        $validated['currency'] = 'INR';
        $validated['product_type'] = $hasVariations ? 'variable' : 'simple';
        $validated['is_variant_enabled'] = $hasVariations;
        $validated['is_active'] = (bool) ($validated['is_active'] ?? false);
        $validated['is_featured'] = (bool) ($validated['is_featured'] ?? false);
        $validated['is_combo'] = (bool) ($validated['is_combo'] ?? false);
        $validated['combo_tagline'] = $validated['combo_tagline'] ?? null;
        $validated['combo_badge'] = $validated['combo_badge'] ?? null;
        $validated['bottom_price'] = isset($validated['bottom_price']) && $validated['bottom_price'] !== ''
            ? round((float) $validated['bottom_price'], 2)
            : null;
        $validated['low_stock_threshold'] = isset($validated['low_stock_threshold']) && $validated['low_stock_threshold'] !== ''
            ? max(0, (int) $validated['low_stock_threshold'])
            : 5;
        $validated['expiry_alert_days'] = isset($validated['expiry_alert_days']) && $validated['expiry_alert_days'] !== ''
            ? max(1, (int) $validated['expiry_alert_days'])
            : 30;
        $validated['reorder_cycle_days'] = isset($validated['reorder_cycle_days']) && $validated['reorder_cycle_days'] !== ''
            ? max(1, (int) $validated['reorder_cycle_days'])
            : 30;
        $variantTypes = [];
        $submittedAttrValues = $request->input('product_attribute_values') ?? [];
        if (! empty($submittedAttrValues)) {
            $attributesList = Attribute::whereIn('id', array_keys($submittedAttrValues))->get();
            foreach ($attributesList as $attr) {
                $variantTypes[$attr->name] = $submittedAttrValues[$attr->id] ?? [];
            }
        }
        $validated['variant_types'] = $variantTypes;

        $accordionTabs = $this->prepareAccordionTabs($request->input('accordion_tabs', []));
        $validated['accordion_tabs'] = $accordionTabs;
        if (empty($validated['description']) && ! empty($accordionTabs)) {
            $firstContentTab = collect($accordionTabs)->first(fn ($t) => ! empty($t['content']));
            if ($firstContentTab) {
                $validated['description'] = $firstContentTab['content'];
            }
        }

        unset($validated['product_attributes'], $validated['product_attribute_values'], $validated['variations']);
        unset(
            $validated['images'],
            $validated['card_image'],
            $validated['card_hover_image'],
            $validated['tag_images'],
            $validated['primary_image_id'],
            $validated['make_uploaded_primary'],
            $validated['remove_card_image'],
            $validated['remove_card_hover_image'],
            $validated['image_order'],
            $validated['gallery_order']
        );
        unset($validated['combo_items'], $validated['has_custom_subscriptions'], $validated['subscription_plans']);
        unset($validated['ingredient_ids'], $validated['ingredient_ids_present']);
        $this->content->unsetTransformSectionFields($validated);

        $createdProduct = DB::transaction(function () use ($validated, $request, $hasVariations, $variations) {
            $product = Product::create($validated);
            $trackStock = ! $product->is_combo && (bool) ($request->track_stock ?? true);
            $this->syncProductIngredients($product, $request);
            $this->syncComboItems($product, $request);
            $this->syncSubscriptionPlans($product, $request);
            $this->content->storeProductCardImages($request, $product);
            $this->content->saveTransformSectionContent($request, $product);
            $this->content->saveBenefitsCardsContent($request, $product);
            $this->content->saveProblemSectionContent($request, $product);
            $this->content->saveFeaturesSectionContent($request, $product);
            $this->content->saveFormulaSectionContent($request, $product);
            $this->content->saveBannerImageContent($request, $product);
            $this->content->saveFaqContent($request, $product);

            $product->update(['tags' => $this->content->prepareProductTags($request)]);

            if ($hasVariations) {
                $this->variants->syncProductVariations($product, $variations);
            } else {
                $variant = $this->variants->ensureSimpleVariant($product);

                Inventory::create([
                    'product_id' => $product->id,
                    'product_variant_id' => $variant->id,
                    'track_stock' => $trackStock,
                    'is_batch_tracked' => true,
                    'stock_qty' => 0,
                    'low_stock_threshold' => $validated['low_stock_threshold'],
                    'is_in_stock' => $product->is_combo || ! $trackStock,
                ]);
            }

            Inventory::create([
                'product_id' => $product->id,
                'product_variant_id' => null,
                'track_stock' => $trackStock,
                'is_batch_tracked' => true,
                'stock_qty' => 0,
                'low_stock_threshold' => $validated['low_stock_threshold'],
                'is_in_stock' => $product->is_combo || ! $trackStock,
            ]);

            // Handle Image Uploads
            if ($request->hasFile('images')) {
                foreach ($request->file('images') as $index => $image) {
                    $path = ImageOptimizer::storeOptimized($image, 'products', 'public', 1200, 82);
                    ProductImage::create([
                        'product_id' => $product->id,
                        'image_path' => $path,
                        'is_primary' => $index === 0,
                        'sort_order' => $index,
                    ]);
                }
            }

            return $product;
        });

        $this->syncGatewaySubscriptionPlansWithFlash($createdProduct);
        $this->forgetStorefrontCatalogCache();

        return redirect()->route('admin.ecommerce.products.index')->with('success', 'Product created successfully.');
    }

    public function updateProblemSolution(Request $request, Product $product, array $validated): RedirectResponse
    {
        $validated = $request->validate([
            'ps_brand_title' => ['nullable', 'string', 'max:255'],
            'ps_product_title' => ['nullable', 'string', 'max:255'],
            'ps_tagline_items' => ['nullable', 'array'],
            'ps_tagline_items.*' => ['nullable', 'string', 'max:120'],
            'ps_left_label' => ['nullable', 'string', 'max:255'],
            'ps_left_cards' => ['nullable', 'array'],
            'ps_left_cards.*.title' => ['nullable', 'string', 'max:120'],
            'ps_left_cards.*.text' => ['nullable', 'string', 'max:255'],
            'ps_left_cards.*.icon' => ['nullable', 'string', 'max:255'],
            'ps_left_card_images' => ['nullable', 'array'],
            'ps_left_card_images.*' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'ps_center_image' => ['nullable', 'string', 'max:255'],
            'ps_center_image_file' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:4096'],
            'ps_right_label' => ['nullable', 'string', 'max:255'],
            'ps_right_cards' => ['nullable', 'array'],
            'ps_right_cards.*.title' => ['nullable', 'string', 'max:120'],
            'ps_right_cards.*.text' => ['nullable', 'string', 'max:255'],
            'ps_right_cards.*.icon' => ['nullable', 'string', 'max:255'],
            'ps_right_card_images' => ['nullable', 'array'],
            'ps_right_card_images.*' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'ps_shelf_left_image' => ['nullable', 'string', 'max:255'],
            'ps_shelf_left_image_file' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
            'ps_shelf_right_image' => ['nullable', 'string', 'max:255'],
            'ps_shelf_right_image_file' => ['nullable', 'image', 'mimes:jpeg,png,jpg,webp', 'max:2048'],
        ]);

        $updates = [
            'ps_brand_title' => trim((string) ($validated['ps_brand_title'] ?? '')) ?: null,
            'ps_product_title' => trim((string) ($validated['ps_product_title'] ?? '')) ?: null,
            'ps_tagline_items' => $this->content->prepareProblemSolutionTagline($validated['ps_tagline_items'] ?? []),
            'ps_left_label' => trim((string) ($validated['ps_left_label'] ?? '')) ?: null,
            'ps_left_cards' => $this->content->prepareProblemSolutionCards($request, 'ps_left_cards', 'ps_left_card_images'),
            'ps_center_image' => $validated['ps_center_image'] ?? null,
            'ps_right_label' => trim((string) ($validated['ps_right_label'] ?? '')) ?: null,
            'ps_right_cards' => $this->content->prepareProblemSolutionCards($request, 'ps_right_cards', 'ps_right_card_images'),
            'ps_shelf_left_image' => $validated['ps_shelf_left_image'] ?? null,
            'ps_shelf_right_image' => $validated['ps_shelf_right_image'] ?? null,
        ];

        $this->content->replaceProblemSolutionImage($request, $product, $updates, 'ps_center_image', 'ps_center_image_file');
        $this->content->replaceProblemSolutionImage($request, $product, $updates, 'ps_shelf_left_image', 'ps_shelf_left_image_file');
        $this->content->replaceProblemSolutionImage($request, $product, $updates, 'ps_shelf_right_image', 'ps_shelf_right_image_file');

        $product->forceFill($updates)->save();
        $this->forgetStorefrontCatalogCache();

        $redirectRoute = $request->boolean('return_to_hub')
            ? route('admin.ecommerce.products.problem-solution.index', ['product_id' => $product->id])
            : route('admin.ecommerce.products.problem-solution.edit', $product);

        return redirect($redirectRoute)->with('success', 'Problem solution section updated successfully.');
    }

    public function update(Request $request, Product $product, array $validated): RedirectResponse
    {

        $variations = $this->variants->normalizedVariations($validated['variations'] ?? []);
        $this->variants->validateVariationSkus($variations, $product);
        $hasVariations = ! empty($variations);

        $validated['slug'] = $this->uniqueProductSlug($validated['name'], $product->id, $validated['slug'] ?? null);
        $validated['sku'] = $this->variants->uniqueProductSku($validated['sku'] ?? null, $validated['name'], $product->id);
        $validated['currency'] = 'INR';
        $validated['product_type'] = $hasVariations ? 'variable' : 'simple';
        $validated['is_variant_enabled'] = $hasVariations;
        $validated['is_active'] = (bool) ($validated['is_active'] ?? false);
        $validated['is_featured'] = (bool) ($validated['is_featured'] ?? false);
        $validated['is_combo'] = (bool) ($validated['is_combo'] ?? false);
        $validated['combo_tagline'] = $validated['combo_tagline'] ?? null;
        $validated['combo_badge'] = $validated['combo_badge'] ?? null;
        $validated['bottom_price'] = isset($validated['bottom_price']) && $validated['bottom_price'] !== ''
            ? round((float) $validated['bottom_price'], 2)
            : null;
        $validated['low_stock_threshold'] = isset($validated['low_stock_threshold']) && $validated['low_stock_threshold'] !== ''
            ? max(0, (int) $validated['low_stock_threshold'])
            : 5;
        $validated['expiry_alert_days'] = isset($validated['expiry_alert_days']) && $validated['expiry_alert_days'] !== ''
            ? max(1, (int) $validated['expiry_alert_days'])
            : 30;
        $validated['reorder_cycle_days'] = isset($validated['reorder_cycle_days']) && $validated['reorder_cycle_days'] !== ''
            ? max(1, (int) $validated['reorder_cycle_days'])
            : 30;
        $variantTypes = [];
        $submittedAttrValues = $request->input('product_attribute_values') ?? [];
        if (! empty($submittedAttrValues)) {
            $attributesList = Attribute::whereIn('id', array_keys($submittedAttrValues))->get();
            foreach ($attributesList as $attr) {
                $variantTypes[$attr->name] = $submittedAttrValues[$attr->id] ?? [];
            }
        }
        $validated['variant_types'] = $variantTypes;

        $accordionTabs = $this->prepareAccordionTabs($request->input('accordion_tabs', []));
        $validated['accordion_tabs'] = $accordionTabs;
        if (empty($validated['description']) && ! empty($accordionTabs)) {
            $firstContentTab = collect($accordionTabs)->first(fn ($t) => ! empty($t['content']));
            if ($firstContentTab) {
                $validated['description'] = $firstContentTab['content'];
            }
        }

        unset($validated['product_attributes'], $validated['product_attribute_values'], $validated['variations']);
        unset(
            $validated['images'],
            $validated['card_image'],
            $validated['card_hover_image'],
            $validated['tag_images'],
            $validated['primary_image_id'],
            $validated['make_uploaded_primary'],
            $validated['remove_card_image'],
            $validated['remove_card_hover_image'],
            $validated['image_order'],
            $validated['gallery_order']
        );
        unset($validated['combo_items'], $validated['has_custom_subscriptions'], $validated['subscription_plans']);
        unset($validated['ingredient_ids'], $validated['ingredient_ids_present']);
        $this->content->unsetProblemSolutionFields($validated);
        $this->content->unsetTransformSectionFields($validated);

        $taxRateChanged = (int) ($product->tax_rate_id ?? 0) !== (int) ($validated['tax_rate_id'] ?? 0);

        DB::transaction(function () use ($product, $validated, $request, $hasVariations, $variations, $taxRateChanged) {
            $product->update($validated);
            $trackStock = ! $product->is_combo && (bool) ($request->track_stock ?? true);
            $this->syncProductIngredients($product, $request);
            $this->syncComboItems($product, $request);
            $this->syncSubscriptionPlans($product, $request, $taxRateChanged);
            $this->content->storeProductCardImages($request, $product);

            $product->update(['tags' => $this->content->prepareProductTags($request)]);
            $this->content->saveTransformSectionContent($request, $product);
            $this->content->saveBenefitsCardsContent($request, $product);
            $this->content->saveProblemSectionContent($request, $product);
            $this->content->saveFeaturesSectionContent($request, $product);
            $this->content->saveFormulaSectionContent($request, $product);
            $this->content->saveBannerImageContent($request, $product);
            $this->content->saveFaqContent($request, $product);

            if ($hasVariations) {
                $this->variants->syncProductVariations($product, $variations, true);
            } else {
                $this->variants->deactivateMissingProductVariations($product);
                $variant = $this->variants->ensureSimpleVariant($product);

                $variantInv = Inventory::where('product_variant_id', $variant->id)->first();
                if (! $variantInv) {
                    Inventory::create([
                        'product_id' => $product->id,
                        'product_variant_id' => $variant->id,
                        'track_stock' => $trackStock,
                        'is_batch_tracked' => true,
                        'stock_qty' => 0,
                        'low_stock_threshold' => $validated['low_stock_threshold'],
                        'is_in_stock' => $product->is_combo || ! $trackStock,
                    ]);
                } else {
                    $variantInv->update([
                        'track_stock' => $trackStock,
                        'low_stock_threshold' => $validated['low_stock_threshold'],
                        'is_batch_tracked' => true,
                    ]);
                }
            }

            $mainInv = Inventory::where('product_id', $product->id)->whereNull('product_variant_id')->first();
            if (! $mainInv) {
                Inventory::create([
                    'product_id' => $product->id,
                    'product_variant_id' => null,
                    'track_stock' => $trackStock,
                    'is_batch_tracked' => true,
                    'stock_qty' => 0,
                    'low_stock_threshold' => $validated['low_stock_threshold'],
                    'is_in_stock' => $product->is_combo || ! $trackStock,
                ]);
            } else {
                $mainInv->update([
                    'track_stock' => $trackStock,
                    'low_stock_threshold' => $validated['low_stock_threshold'],
                    'is_batch_tracked' => true,
                ]);
            }

            app(InventoryBatchService::class)->recalculateParentAggregate($product->id);

            // Handle gallery uploads and unified order (supporting mixed existing + new drag-and-drop reordering)
            $requestedPrimaryId = $request->input('primary_image_id');
            $requestedImageOrder = $request->input('image_order');
            $requestedGalleryOrder = $request->input('gallery_order');

            $newImagesByIndex = [];
            if ($request->hasFile('images')) {
                $currentPrimary = $product->images()->where('is_primary', true)->first();
                $currentPrimaryMissing = ! $currentPrimary
                    || (! Str::startsWith($currentPrimary->image_path, ['img/', 'assets/', 'http://', 'https://'])
                        && ! Storage::disk('public')->exists($currentPrimary->image_path));
                $promoteUploaded = $request->boolean('make_uploaded_primary') || $currentPrimaryMissing;

                $lastSortOrder = $product->images()->max('sort_order') ?? -1;
                foreach (array_values($request->file('images')) as $index => $image) {
                    $path = ImageOptimizer::storeOptimized($image, 'products', 'public', 1200, 82);
                    $newImagesByIndex[$index] = ProductImage::create([
                        'product_id' => $product->id,
                        'image_path' => $path,
                        'is_primary' => false,
                        'sort_order' => $lastSortOrder + $index + 1,
                    ]);
                }

                if (is_array($requestedGalleryOrder) && $requestedGalleryOrder !== []) {
                    $this->applyUnifiedGalleryOrder(
                        $product,
                        $requestedGalleryOrder,
                        $newImagesByIndex,
                        $request->boolean('make_uploaded_primary') || $currentPrimaryMissing
                    );
                } else {
                    if (is_array($requestedImageOrder) && $requestedImageOrder !== []) {
                        $this->applyImageOrder($product, $requestedImageOrder, $requestedPrimaryId ? (int) $requestedPrimaryId : null);
                    } elseif ($requestedPrimaryId && $product->images()->where('id', $requestedPrimaryId)->exists()) {
                        $product->images()->update(['is_primary' => false]);
                        $product->images()->where('id', $requestedPrimaryId)->update(['is_primary' => true]);
                    }

                    if ($promoteUploaded && isset($newImagesByIndex[0])) {
                        $product->images()->update(['is_primary' => false]);
                        $newImagesByIndex[0]->update(['is_primary' => true]);
                    }
                }
            } elseif (is_array($requestedGalleryOrder) && $requestedGalleryOrder !== []) {
                $this->applyUnifiedGalleryOrder($product, $requestedGalleryOrder, [], false);
            } elseif (is_array($requestedImageOrder) && $requestedImageOrder !== []) {
                $this->applyImageOrder($product, $requestedImageOrder, $requestedPrimaryId ? (int) $requestedPrimaryId : null);
            } elseif ($requestedPrimaryId && $product->images()->where('id', $requestedPrimaryId)->exists()) {
                $product->images()->update(['is_primary' => false]);
                $product->images()->where('id', $requestedPrimaryId)->update(['is_primary' => true]);
            }
        });

        $this->syncGatewaySubscriptionPlansWithFlash($product->fresh());
        $this->forgetStorefrontCatalogCache();

        return redirect()->route('admin.ecommerce.products.index')->with('success', 'Product updated successfully.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        $product->delete();
        $this->forgetStorefrontCatalogCache();

        return back()->with('success', 'Product moved to trash successfully.');
    }

    public function restore(int $product): RedirectResponse
    {
        $trashedProduct = Product::onlyTrashed()->findOrFail($product);
        $trashedProduct->restore();
        $this->forgetStorefrontCatalogCache();

        return back()->with('success', 'Product restored successfully.');
    }

    public function forceDestroy(int $product): RedirectResponse
    {
        $trashedProduct = Product::onlyTrashed()->with(['images'])->findOrFail($product);

        $this->permanentlyDeleteProduct($trashedProduct);
        $this->forgetStorefrontCatalogCache();

        return back()->with('success', 'Product permanently deleted successfully.');
    }

    public function bulkForceDestroy(array $validated): RedirectResponse
    {

        $products = Product::onlyTrashed()
            ->with(['images'])
            ->whereIn('id', $validated['product_ids'])
            ->get();

        foreach ($products as $product) {
            $this->permanentlyDeleteProduct($product);
        }
        $this->forgetStorefrontCatalogCache();

        return back()->with('success', $products->count().' product(s) permanently deleted successfully.');
    }

    private function permanentlyDeleteProduct(Product $product): void
    {
        if ($product->card_image_path) {
            Storage::disk('public')->delete($product->card_image_path);
        }

        if ($product->card_hover_image_path) {
            Storage::disk('public')->delete($product->card_hover_image_path);
        }

        $this->content->deleteTransformImage($product->transform_main_image);
        collect($product->transform_results ?? [])
            ->pluck('image')
            ->each(fn ($path) => $this->content->deleteTransformImage($path));

        foreach ($product->images as $image) {
            Storage::disk('public')->delete($image->image_path);
        }

        $product->forceDelete();
    }

    public function updateInventory(Product $product, array $validated): RedirectResponse
    {
        $trackStock = ! $product->is_combo && (bool) ($validated['track_stock'] ?? true);
        $lowThreshold = $validated['low_stock_threshold'] ?? 5;

        DB::transaction(function () use ($product, $validated, $trackStock, $lowThreshold): void {
            $inventory = Inventory::firstOrCreate(
                ['product_id' => $product->id, 'product_variant_id' => null],
                ['track_stock' => $trackStock, 'is_batch_tracked' => true, 'stock_qty' => 0, 'is_in_stock' => ! $trackStock]
            );

            $inventory->update([
                'track_stock' => array_key_exists('track_stock', $validated) && ! $product->is_combo ? $trackStock : $inventory->track_stock,
                'low_stock_threshold' => $validated['low_stock_threshold'] ?? $inventory->low_stock_threshold ?? $lowThreshold,
                'is_batch_tracked' => true,
            ]);

            if (! $product->is_variant_enabled && ! $product->is_combo) {
                $simpleVariant = $product->variants()->where('is_active', true)->orderByDesc('is_default')->orderBy('id')->first();
                if ($simpleVariant && $simpleVariant->inventory) {
                    $simpleVariant->inventory->update([
                        'track_stock' => array_key_exists('track_stock', $validated) ? $trackStock : $simpleVariant->inventory->track_stock,
                        'low_stock_threshold' => $validated['low_stock_threshold'] ?? $simpleVariant->inventory->low_stock_threshold ?? $lowThreshold,
                    ]);
                    app(InventoryBatchService::class)->recalculateSellableStock($product->id, (int) $simpleVariant->id);

                    return;
                }
            }

            app(InventoryBatchService::class)->recalculateParentAggregate($product->id);
        });

        $this->forgetStorefrontCatalogCache();

        return back()->with('success', 'Inventory settings saved. Stock quantities are calculated strictly from active batches.');
    }

    /**
     * Apply a unified gallery order mixing existing image IDs (`existing:12`) and newly uploaded
     * file indexes (`new:0`). Strictly scoped to $product->id (IDOR-safe).
     *
     * @param  array<int, string>  $tokens
     * @param  array<int, ProductImage>  $newImagesByIndex
     * @return array{image_ids: list<int>, primary_image_id: ?int}
     */
    private function applyUnifiedGalleryOrder(
        Product $product,
        array $tokens,
        array $newImagesByIndex,
        bool $forceFirstNewPrimary = false
    ): array {
        $existingIds = ProductImage::query()
            ->where('product_id', $product->id)
            ->lockForUpdate()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($existingIds === []) {
            return ['image_ids' => [], 'primary_image_id' => null];
        }

        $existingLookup = array_flip($existingIds);
        $orderedIds = [];

        foreach ($tokens as $rawToken) {
            $token = trim((string) $rawToken);
            if (preg_match('/^existing:(\d+)$/', $token, $m)) {
                $id = (int) $m[1];
                if (isset($existingLookup[$id]) && ! in_array($id, $orderedIds, true)) {
                    $orderedIds[] = $id;
                }
            } elseif (preg_match('/^new:(\d+)$/', $token, $m)) {
                $idx = (int) $m[1];
                if (isset($newImagesByIndex[$idx])) {
                    $id = (int) $newImagesByIndex[$idx]->id;
                    if (isset($existingLookup[$id]) && ! in_array($id, $orderedIds, true)) {
                        $orderedIds[] = $id;
                    }
                }
            }
        }

        foreach ($existingIds as $id) {
            if (! in_array($id, $orderedIds, true)) {
                $orderedIds[] = $id;
            }
        }

        $primaryId = $orderedIds[0];
        if ($forceFirstNewPrimary && isset($newImagesByIndex[0])) {
            $firstNewId = (int) $newImagesByIndex[0]->id;
            if (isset($existingLookup[$firstNewId])) {
                $primaryId = $firstNewId;
                // Keep visual order coherent by placing primary at position 0.
                $orderedIds = array_values(array_merge([$primaryId], array_filter($orderedIds, fn ($id) => $id !== $primaryId)));
            }
        }

        foreach ($orderedIds as $position => $id) {
            ProductImage::query()
                ->where('product_id', $product->id)
                ->whereKey($id)
                ->update([
                    'sort_order' => $position,
                    'is_primary' => $id === $primaryId,
                ]);
        }

        return ['image_ids' => $orderedIds, 'primary_image_id' => $primaryId];
    }

    /**
     * Persist gallery sort_order for a product or combo pack (IDOR-safe: strictly scoped to $product->id).
     * Sets the first image in the resulting order as primary so Product::images() matches the dragged order.
     *
     * @param  array<int, int|string>  $imageIds
     * @return array{image_ids: list<int>, primary_image_id: ?int}
     */
    public function reorderImages(Product $product, array $imageIds): array
    {
        $result = DB::transaction(fn (): array => $this->applyImageOrder($product, $imageIds, null));
        $this->forgetStorefrontCatalogCache();

        return $result;
    }

    /**
     * @param  array<int, int|string>  $imageIds
     * @return array{image_ids: list<int>, primary_image_id: ?int}
     */
    private function applyImageOrder(Product $product, array $imageIds, ?int $explicitPrimaryId = null): array
    {
        $existingIds = ProductImage::query()
            ->where('product_id', $product->id)
            ->lockForUpdate()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($existingIds === []) {
            return ['image_ids' => [], 'primary_image_id' => null];
        }

        $existingLookup = array_flip($existingIds);
        $orderedIds = [];
        foreach ($imageIds as $rawId) {
            $id = (int) $rawId;
            if (isset($existingLookup[$id]) && ! in_array($id, $orderedIds, true)) {
                $orderedIds[] = $id;
            }
        }
        foreach ($existingIds as $id) {
            if (! in_array($id, $orderedIds, true)) {
                $orderedIds[] = $id;
            }
        }

        $primaryId = ($explicitPrimaryId !== null && isset($existingLookup[$explicitPrimaryId]))
            ? $explicitPrimaryId
            : $orderedIds[0];

        foreach ($orderedIds as $position => $id) {
            ProductImage::query()
                ->where('product_id', $product->id)
                ->whereKey($id)
                ->update([
                    'sort_order' => $position,
                    'is_primary' => $id === $primaryId,
                ]);
        }

        return ['image_ids' => $orderedIds, 'primary_image_id' => $primaryId];
    }

    public function deleteImage(ProductImage $image, bool $expectsJson = false): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $productId = $image->product_id;
        $wasPrimary = (bool) $image->is_primary;

        Storage::disk('public')->delete($image->image_path);

        $image->delete();

        $nextPrimaryId = null;
        if ($wasPrimary) {
            $nextImage = ProductImage::where('product_id', $productId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->first();
            if ($nextImage) {
                $nextImage->update(['is_primary' => true]);
                $nextPrimaryId = (int) $nextImage->id;
            }
        } else {
            $nextPrimaryId = ProductImage::where('product_id', $productId)
                ->where('is_primary', true)
                ->value('id');
            $nextPrimaryId = $nextPrimaryId ? (int) $nextPrimaryId : null;
        }

        // Normalize remaining sort_order sequentially.
        $remainingIds = ProductImage::where('product_id', $productId)
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('id');
        foreach ($remainingIds as $position => $remainingId) {
            ProductImage::whereKey($remainingId)->update(['sort_order' => $position]);
        }

        $this->forgetStorefrontCatalogCache();

        if ($expectsJson) {
            return response()->json([
                'success' => true,
                'message' => 'Image removed successfully.',
                'next_primary_id' => $nextPrimaryId,
            ]);
        }

        return back()->with('success', 'Image removed successfully.');
    }

    public function prepareAccordionTabs(array $tabs): array
    {
        $cleaned = [];
        foreach ($tabs as $tab) {
            $title = trim((string) ($tab['title'] ?? ''));
            $content = trim((string) ($tab['content'] ?? ''));
            if ($title !== '' || $content !== '') {
                $cleaned[] = [
                    'title' => $title,
                    'content' => $content,
                ];
            }
        }

        return $cleaned;
    }

    private function forgetStorefrontCatalogCache(): void
    {
        StorefrontCache::forgetCatalogAndHome();
    }

    protected function syncComboItems(Product $product, Request $request): void
    {
        $isCombo = (bool) $request->input('is_combo', false);
        if (! $isCombo) {
            $product->comboItems()->delete();

            return;
        }

        $comboItems = $request->input('combo_items', []);
        $product->comboItems()->delete();

        // Aggregate quantities by child_variant_id to prevent any duplicate key violations
        $aggregated = [];
        foreach ($comboItems as $item) {
            $variantId = (int) ($item['child_variant_id'] ?? 0);
            $qty = (int) ($item['quantity'] ?? 0);
            if ($variantId > 0 && $qty > 0) {
                $aggregated[$variantId] = ($aggregated[$variantId] ?? 0) + $qty;
            }
        }

        foreach ($aggregated as $variantId => $quantity) {
            ProductComboItem::create([
                'combo_product_id' => $product->id,
                'child_variant_id' => $variantId,
                'quantity' => $quantity,
            ]);
        }
    }

    protected function syncSubscriptionPlans(Product $product, Request $request, bool $taxRateChanged = false): void
    {
        $hasCustom = (bool) $request->input('has_custom_subscriptions', false);
        $cashfree = app(CashfreeSubscriptionService::class);

        if (! $hasCustom) {
            $product->subscriptionPlans()->delete();
            $defaultPlans = ProductSubscriptionPlan::whereNull('product_id')
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('duration_months')
                ->get();

            $activeDefaultIds = $defaultPlans->pluck('id')->all();
            ProductCashfreeSubscriptionPlan::where('product_id', $product->id)
                ->when(! empty($activeDefaultIds), fn ($q) => $q->whereNotIn('plan_id', $activeDefaultIds))
                ->when(empty($activeDefaultIds), fn ($q) => $q)
                ->delete();

            foreach ($defaultPlans as $defaultPlan) {
                $cashfree->prepareDefaultPlanMapping($defaultPlan, $product, $taxRateChanged);
            }

            return;
        }

        ProductCashfreeSubscriptionPlan::where('product_id', $product->id)->delete();

        $submittedPlans = $request->input('subscription_plans', []);
        $existingPlanIds = $product->subscriptionPlans()->pluck('id')->all();
        $keptPlanIds = [];

        foreach ($submittedPlans as $index => $planData) {
            if (empty($planData['duration_months']) || ! isset($planData['month_1_price']) || ! isset($planData['recurring_price'])) {
                continue;
            }

            $planAttributes = [
                'product_id' => $product->id,
                'duration_months' => (int) $planData['duration_months'],
                'month_1_price' => (float) $planData['month_1_price'],
                'recurring_price' => (float) $planData['recurring_price'],
                'badge_text' => ! empty($planData['badge_text']) ? trim($planData['badge_text']) : null,
                'free_gift_variant_id' => ! empty($planData['free_gift_variant_id']) ? (int) $planData['free_gift_variant_id'] : null,
                'free_gift_label' => ! empty($planData['free_gift_label']) ? trim($planData['free_gift_label']) : null,
                'is_active' => isset($planData['is_active']) ? (bool) $planData['is_active'] : true,
                'sort_order' => isset($planData['sort_order']) ? (int) $planData['sort_order'] : $index + 1,
            ];

            if (! empty($planData['id']) && in_array((int) $planData['id'], $existingPlanIds)) {
                $plan = ProductSubscriptionPlan::find($planData['id']);
                if ($plan) {
                    $pricingOrDurationChanged = $taxRateChanged
                        || (int) $plan->duration_months !== $planAttributes['duration_months']
                        || round((float) $plan->month_1_price, 2) !== round($planAttributes['month_1_price'], 2)
                        || round((float) $plan->recurring_price, 2) !== round($planAttributes['recurring_price'], 2);

                    if ($pricingOrDurationChanged) {
                        $planAttributes['cashfree_plan_version'] = max(1, (int) ($plan->cashfree_plan_version ?: 1)) + 1;
                        $planAttributes['cashfree_plan_id'] = null;
                        $planAttributes['cashfree_plan_synced_at'] = null;
                    }

                    $plan->update($planAttributes);
                    if (empty($plan->cashfree_plan_id)) {
                        $plan->forceFill(['cashfree_plan_id' => $plan->expectedCashfreePlanId($product)])->save();
                    }
                    $keptPlanIds[] = $plan->id;
                }
            } else {
                $planAttributes['cashfree_plan_version'] = 1;
                $created = ProductSubscriptionPlan::create($planAttributes);
                $created->forceFill(['cashfree_plan_id' => $created->expectedCashfreePlanId($product)])->save();
                $keptPlanIds[] = $created->id;
            }
        }

        $toDelete = array_diff($existingPlanIds, $keptPlanIds);
        if (! empty($toDelete)) {
            ProductSubscriptionPlan::whereIn('id', $toDelete)->delete();
        }
    }

    private function syncGatewaySubscriptionPlansWithFlash(Product $product): void
    {
        $syncSummary = app(CashfreeSubscriptionService::class)->syncAllPlansForProduct($product);
        if ($syncSummary['failed'] > 0 && ! empty($syncSummary['errors'])) {
            session()->flash(
                'warning',
                'Cashfree plan sync deferred: '.implode(' | ', array_unique($syncSummary['errors']))
            );
        }
    }

    private function syncProductIngredients(Product $product, Request $request): void
    {
        if (! $request->boolean('ingredient_ids_present')) {
            return;
        }

        $ingredientIds = collect($request->input('ingredient_ids', []))
            ->filter(fn ($id) => is_numeric($id))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $product->ingredients()->sync($ingredientIds);
    }

    public function uniqueProductSlug(string $name, ?int $ignoreProductId = null, ?string $customSlug = null): string
    {
        $baseSlug = Str::slug($customSlug ?: $name);
        if ($baseSlug === '') {
            $baseSlug = 'product-'.Str::lower(Str::random(6));
        }

        $slug = $baseSlug;
        $counter = 1;

        while (Product::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreProductId, fn ($q) => $q->where('id', '!=', $ignoreProductId))
            ->exists()) {
            $slug = "{$baseSlug}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
