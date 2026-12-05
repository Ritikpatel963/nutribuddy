@extends('layouts.main')
@section('title', "NutriBuddy – India's #1 Kids Wellness Gummy")

@push('styles')
    <link rel="stylesheet"
        href="{{ asset('assets/css/product.css') }}?v={{ filemtime(public_path('assets/css/product.css')) }}">
@endpush

@section('content')
    @php
        $isKadhaProduct = str_contains(strtolower($product->name ?? ''), 'kadha') || str_contains(strtolower($product->slug ?? ''), 'kadha');
        $isBrainBoosterProduct = str_contains(strtolower($product->name ?? ''), 'brain booster') || str_contains(strtolower($product->slug ?? ''), 'brain-booster');
        $isAgeAttribute = static fn($attributeName) => str_contains(strtolower(trim((string) $attributeName)), 'age')
            || str_contains(strtolower(trim((string) $attributeName)), 'suitable');
        $isSizeAttribute = static fn($attributeName) => in_array(strtolower(trim((string) $attributeName)), ['size', 'pack size'], true);

        $variantProducts = $product->variants
            ->filter(fn($variant) => $variant->is_active && !empty($variant->attributes))
            ->map(function ($variant) use ($isKadhaProduct) {
                if ($isKadhaProduct && is_array($variant->attributes)) {
                    $variant->attributes = array_filter(
                        $variant->attributes,
                        fn($key) => strtolower(trim((string) $key)) !== 'color',
                        ARRAY_FILTER_USE_KEY
                    );
                }
                return $variant;
            })
            ->values();
        $defVariant =
            $variantProducts->firstWhere('is_default', true) ?:
            $variantProducts->first() ?:
            $product->variants
                ->where('is_active', true)
                ->sortBy([['is_default', 'desc'], ['position', 'asc'], ['id', 'asc']])
                ->first() ?:
            null;

        $initialPrice = $defVariant ? $defVariant->display_price : $product->display_price;
        $initialComparePrice = $defVariant
            ? $defVariant->display_compare_price ?? 0
            : $product->display_compare_price ?? 0;

        $defVariantAttributes = $defVariant?->attributes ?? [];
        if ($isKadhaProduct && is_array($defVariantAttributes)) {
            $defVariantAttributes = array_filter(
                $defVariantAttributes,
                fn($key) => strtolower(trim((string) $key)) !== 'color',
                ARRAY_FILTER_USE_KEY
            );
        }
        $variantAge = collect($defVariantAttributes)->first(
            fn($value, $key) => $isAgeAttribute($key) && trim((string) $value) !== ''
        );
        $defAge = $product->age_group ?: ($variantAge ?: '4+');
        $defPack = $product->pack_size ?: $defVariantAttributes['Pack Size'] ?? '';
        $defFlavour = $product->flavor ?: $defVariantAttributes['Flavour'] ?? '';
        $purchaseUnitLabel = '1 box (30 gummies)';
        $productKey = strtolower((string) ($product->slug ?: $product->name));
        $fallbackProductImage = str_contains($productKey, 'kadha')
            ? asset('img/newwkadha.png')
            : ($isBrainBoosterProduct
                ? asset('assets/brain-gallery/01-meet-your-brain-buddy-640.webp')
                : asset('img/product2.png'));
        $productImageUrl = function ($imagePath = null) use ($fallbackProductImage) {
            return \App\Models\Product::resolveImageUrl($imagePath) ?: $fallbackProductImage;
        };
        $galleryImages = $product->images
            ->sortBy([['is_primary', 'desc'], ['sort_order', 'asc'], ['id', 'asc']])
            ->filter(fn($img) => \App\Models\Product::resolveImageUrl($img->image_path) !== null)
            ->values();
        $galleryUrls = $galleryImages
            ->map(fn($img) => \App\Models\Product::resolveImageUrl($img->image_path))
            ->filter()
            ->values();
        if ($galleryUrls->isEmpty()) {
            $cardFallbackUrl = \App\Models\Product::resolveFirstExistingImage(
                [$product->card_image_path, $product->card_hover_image_path]
            );
            $galleryUrls = collect([$cardFallbackUrl ?: $fallbackProductImage]);
        }
        $mainGalleryImage = $galleryImages->first();
        $mainGalleryImageUrl = $galleryUrls->first() ?: $fallbackProductImage;
        $familyCatalog = collect([$product])->concat($relatedProducts ?? collect())->unique('id')->values();
        $familyProducts = isset($familyProducts)
            ? collect($familyProducts)->values()
            : $familyCatalog->filter(fn($candidate) => !$candidate->is_combo)->values();
        $familyComboProducts = isset($familyComboProducts)
            ? collect($familyComboProducts)->values()
            : collect();
        $storewideSubscriptionPlans = isset($storewideSubscriptionPlans)
            ? collect($storewideSubscriptionPlans)->values()
            : \App\Models\ProductSubscriptionPlan::query()
                ->whereNull('product_id')
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('duration_months')
                ->get();

        $familyProductImage = function ($familyProduct) use ($product, $productImageUrl) {
            if (!$familyProduct) {
                return asset('img/product2.png');
            }
            $image = $familyProduct->id === $product->id
                ? ($familyProduct->images->firstWhere('is_primary', true) ?: $familyProduct->images->first())
                : ($familyProduct->primaryImage ?: $familyProduct->images->first());
            $imagePath = $familyProduct->card_image_path ?: $image?->image_path;

            return $productImageUrl($imagePath) ?: asset('img/product2.png');
        };

        $isComboChildrenAvailable = static function ($comboProduct): bool {
            if (!$comboProduct || !$comboProduct->is_combo) {
                return true;
            }
            foreach ($comboProduct->comboItems as $comboItem) {
                $childVariant = $comboItem->childVariant;
                $inv = $childVariant?->inventory;
                if ($inv && $inv->track_stock) {
                    $available = max(0, (int) $inv->stock_qty - (int) $inv->reserved_qty);
                    if ($available < max(1, (int) $comboItem->quantity)) {
                        return false;
                    }
                }
            }
            return true;
        };
        $variantAttributeGroups = [];
        if (!empty($product->variant_types)) {
            $variantAttributeGroups = $product->variant_types;
        } else {
            foreach ($variantProducts as $variant) {
                foreach ($variant->attributes ?? [] as $name => $value) {
                    $variantAttributeGroups[$name] ??= [];
                    if ($value !== '' && !in_array($value, $variantAttributeGroups[$name], true)) {
                        $variantAttributeGroups[$name][] = $value;
                    }
                }
            }
        }
        if ($isKadhaProduct && is_array($variantAttributeGroups)) {
            $variantAttributeGroups = array_filter(
                $variantAttributeGroups,
                fn($key) => strtolower(trim((string) $key)) !== 'color',
                ARRAY_FILTER_USE_KEY
            );
        }
        $ageVariantAttributeName = null;
        $ageVariantValues = [];
        foreach ($variantProducts as $variant) {
            foreach ($variant->attributes ?? [] as $attributeName => $value) {
                if (!$isAgeAttribute($attributeName) || trim((string) $value) === '') {
                    continue;
                }

                $ageVariantAttributeName ??= $attributeName;
                if (
                    strcasecmp(trim((string) $ageVariantAttributeName), trim((string) $attributeName)) === 0 &&
                    !in_array($value, $ageVariantValues, true)
                ) {
                    $ageVariantValues[] = $value;
                }
            }
        }
        foreach (array_keys($variantAttributeGroups) as $attributeName) {
            if ($isAgeAttribute($attributeName)) {
                unset($variantAttributeGroups[$attributeName]);
            }
        }
        $hasAgeVariantGroup = $ageVariantAttributeName !== null && !empty($ageVariantValues);
        if ($hasAgeVariantGroup) {
            $variantAttributeGroups[$ageVariantAttributeName] = $ageVariantValues;
        }
        $ageDisplayGroup = $hasAgeVariantGroup
            ? ['attribute' => $ageVariantAttributeName, 'values' => $ageVariantValues, 'is_static_age' => false]
            : ($defAge ? ['attribute' => null, 'values' => [$defAge], 'is_static_age' => true] : null);
        $variantDisplayGroups = [];
        $ageDisplayGroupInserted = false;
        foreach ($variantAttributeGroups as $attributeName => $values) {
            if ($isAgeAttribute($attributeName)) {
                continue;
            }

            $variantDisplayGroups[] = ['attribute' => $attributeName, 'values' => $values, 'is_static_age' => false];
            if ($isSizeAttribute($attributeName) && $ageDisplayGroup) {
                $variantDisplayGroups[] = $ageDisplayGroup;
                $ageDisplayGroupInserted = true;
            }
        }
        if (!$ageDisplayGroupInserted && $ageDisplayGroup) {
            $variantDisplayGroups[] = $ageDisplayGroup;
        }
        $initialSelectedAttributes = $defVariantAttributes;
        foreach ($variantAttributeGroups as $attrName => $values) {
            $hasGroupSelection = false;
            foreach ($initialSelectedAttributes as $k => $v) {
                if (strcasecmp(trim((string) $k), trim((string) $attrName)) === 0) {
                    $hasGroupSelection = true;
                    break;
                }
            }
            if (!$hasGroupSelection && !empty($values)) {
                $initialSelectedAttributes[$attrName] = $values[0];
            }
        }
        $initialSelectedLabel = collect($initialSelectedAttributes)
            ->filter(fn($value) => trim((string) $value) !== '')
            ->map(fn($value, $key) => $key . ': ' . $value)
            ->implode(' / ');
        $frontendVariants = $variantProducts
            ->map(function ($variant) use ($product, $isKadhaProduct) {
                $attrs = $variant->attributes ?? [];
                if ($isKadhaProduct && is_array($attrs)) {
                    $attrs = array_filter(
                        $attrs,
                        fn($key) => strtolower(trim((string) $key)) !== 'color',
                        ARRAY_FILTER_USE_KEY
                    );
                }
                $price = (float) $variant->display_price;
                $comparePrice = (float) ($variant->display_compare_price ?? 0);
                $stockQty = (int) ($variant->inventory?->stock_qty ?? 0);
                return [
                    'id' => $variant->id,
                    'name' => $variant->name,
                    'sku' => $variant->sku,
                    'attributes' => $attrs,
                    'price' => $price,
                    'compare_price' => $comparePrice,
                    'save_amount' => max(0, $comparePrice - $price),
                    'discount_percent' =>
                        $comparePrice > $price ? round((($comparePrice - $price) / $comparePrice) * 100) : 0,
                    'coins' => \App\Services\Loyalty\CoinRewardCalculator::forAmount($price),
                    'stock_qty' => $stockQty,
                    'track_stock' => (bool) ($variant->inventory?->track_stock ?? false),
                    'is_in_stock' => (bool) ($variant->inventory?->is_in_stock ?? true),
                    'available' =>
                        !$variant->inventory?->track_stock ||
                        (($variant->inventory?->is_in_stock ?? true) && $stockQty > 0),
                ];
            })
            ->values();

        $dbPlans = $product->subscriptionPlans->isNotEmpty()
            ? $product->subscriptionPlans
            : \App\Models\ProductSubscriptionPlan::where(function ($q) use ($product) {
                $q->where('product_id', $product->id)->orWhereNull('product_id');
            })->where('is_active', true)->orderBy('sort_order')->orderBy('duration_months')->get();

        if ($dbPlans->isEmpty()) {
            $dbPlans = collect([
                new \App\Models\ProductSubscriptionPlan(['id' => 1, 'duration_months' => 2, 'month_1_price' => 649, 'recurring_price' => 599, 'badge_text' => null, 'free_gift_label' => null]),
                new \App\Models\ProductSubscriptionPlan(['id' => 2, 'duration_months' => 3, 'month_1_price' => 649, 'recurring_price' => 579, 'badge_text' => 'Recommended', 'free_gift_label' => null]),
                new \App\Models\ProductSubscriptionPlan(['id' => 3, 'duration_months' => 4, 'month_1_price' => 649, 'recurring_price' => 569, 'badge_text' => 'Best value', 'free_gift_label' => 'Free Tasty Kadha']),
            ]);
        }

        $subscriptionPlansList = $dbPlans->map(function ($plan) use ($initialComparePrice, $initialPrice) {
            $calc = $plan->calculateTotal((float) ($initialComparePrice ?: $initialPrice));
            return [
                'id' => $plan->id,
                'months' => (int) $plan->duration_months,
                'month_1_price' => (float) $plan->month_1_price,
                'monthly_price' => (float) $plan->recurring_price,
                'total' => $calc['total'],
                'saving' => $calc['saving'],
                'badge' => $plan->badge_text,
                'free_gift' => $plan->free_gift_label,
            ];
        })->values();

        $lowestSubMonthly = $subscriptionPlansList->min('monthly_price') ?: 569;

        $problemSolutionAsset = function (?string $path, ?string $fallback = null) {
            $path = trim((string) $path);
            if ($path !== '') {
                if (\Illuminate\Support\Str::startsWith($path, ['img/', 'assets/', '/img/', '/assets/'])) {
                    return asset(ltrim($path, '/'));
                }

                if (\Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
                    return route('storage.public', ['path' => $path]);
                }
            }

            if ($fallback) {
                return \Illuminate\Support\Str::startsWith($fallback, ['img/', 'assets/', '/img/', '/assets/'])
                    ? asset(ltrim($fallback, '/'))
                    : asset('img/' . ltrim($fallback, '/'));
            }

            return '';
        };
        $transformDescription = trim((string) ($product->transform_description ?? ''));
        $transformBeforeImagePath = trim((string) ($product->transform_before_image ?: $product->transform_main_image ?: ''));
        $transformAfterImagePath = trim((string) ($product->transform_after_image ?? ''));
        $transformBeforeLabel = trim((string) ($product->transform_before_label ?? ''));
        $transformBeforeSublabel = trim((string) ($product->transform_before_sublabel ?? ''));
        $transformAfterLabel = trim((string) ($product->transform_after_label ?? ''));
        $transformAfterSublabel = trim((string) ($product->transform_after_sublabel ?? ''));
        $transformResults = collect(is_array($product->transform_results) ? $product->transform_results : [])
            ->filter(function ($result) {
                if (!is_array($result)) {
                    return false;
                }

                return collect(['image', 'title', 'description', 'week'])
                    ->contains(fn ($field) => trim((string) ($result[$field] ?? '')) !== '');
            })
            ->values()
            ->all();
        $hasTransformContent = $transformDescription !== ''
            || $transformBeforeImagePath !== ''
            || $transformAfterImagePath !== ''
            || $transformBeforeLabel !== ''
            || $transformBeforeSublabel !== ''
            || $transformAfterLabel !== ''
            || $transformAfterSublabel !== ''
            || $transformResults !== [];
        $transformColors = ['rgba(255,77,143,.12)', 'rgba(0,191,255,.12)', 'rgba(0,214,143,.12)', 'rgba(255,214,0,.15)'];
    @endphp


    <div class="pdp-hero">
        <nav class="pdp-breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('home') }}">Home</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route('product') }}">Products</a>
            <span aria-hidden="true">/</span>
            <span aria-current="page">{{ $product->name }}</span>
        </nav>

        <!-- LEFT: Gallery -->
        <div class="pdp-gallery">
            <div class="main-img-wrap">
                @if ($product->is_featured)
                    <div class="badge-bestseller">Best Seller</div>
                @endif
                @if ($initialComparePrice > $initialPrice)
                    @php
                        $discount = round((($initialComparePrice - $initialPrice) / $initialComparePrice) * 100);
                    @endphp
                    <div class="badge-discount" id="pdpDiscountBadge">{{ $discount }}% OFF</div>
                @else
                    <div class="badge-discount d-none" id="pdpDiscountBadge"></div>
                @endif

                <div class="p-image" style="display:flex;align-items:center;justify-content:center;height:100%;width:100%;line-height:1">
                    <img src="{{ $mainGalleryImageUrl }}" alt="{{ $product->name }}"
                        id="mainPdpImage">
                </div>
            </div>
            <div class="thumb-row">
                @foreach ($galleryUrls as $thumbImageUrl)
                    <div class="thumb {{ $loop->first ? 'active' : '' }}"
                        onclick="changePdpImage(this, '{{ $thumbImageUrl }}', {{ $loop->iteration }})"
                        aria-label="View product image {{ $loop->iteration }}" role="button" tabindex="0">
                        <img src="{{ $thumbImageUrl }}" alt="{{ $product->name }}">
                    </div>
                @endforeach
            </div>
            <div class="pdp-gallery-caption" data-gallery-caption>
                <span><b data-gallery-count>1 / {{ max(1, $galleryUrls->count()) }}</b><small>Meet your buddy</small></span>
                <div class="pdp-gallery-controls">
                    <button type="button" data-gallery-prev aria-label="Previous image">‹</button>
                    <button type="button" data-gallery-next aria-label="Next image">›</button>
                    <button type="button" class="pdp-gallery-zoom" data-gallery-zoom aria-label="Zoom image">⛶ <span>Zoom</span></button>
                </div>
            </div>
            <dialog class="pdp-gallery-dialog" data-gallery-dialog aria-label="Product image zoom">
                <div class="pdp-gallery-dialog-head">
                    <strong>Product gallery · <span data-gallery-dialog-count>1 / {{ max(1, $galleryUrls->count()) }}</span></strong>
                    <button type="button" class="pdp-gallery-dialog-close" data-gallery-close aria-label="Close zoom">×</button>
                </div>
                <button type="button" class="pdp-gallery-dialog-nav pdp-gallery-dialog-prev" data-gallery-dialog-prev aria-label="Previous image">‹</button>
                <img src="{{ $mainGalleryImageUrl }}" alt="{{ $product->name }}">
                <button type="button" class="pdp-gallery-dialog-nav pdp-gallery-dialog-next" data-gallery-dialog-next aria-label="Next image">›</button>
                <p class="pdp-gallery-dialog-caption">Meet your buddy</p>
            </dialog>
        </div>

        <!-- RIGHT: Info -->
        <div class="pdp-info">
            <div class="pdp-title-line">
                <h1 class="pdp-name">{{ $isBrainBoosterProduct ? 'Brain Booster Gummies' : $product->name }}</h1>
                <a href="#reviews" class="pdp-rating" style="text-decoration: none;">
                    @if ($isBrainBoosterProduct)
                        <span class="pdp-rating-summary">
                            <span class="stars" aria-label="5 out of 5 stars">&#9733;&#9733;&#9733;&#9733;&#9733;</span>
                            <b class="rating-val">5.0</b>
                        </span>
                        <small class="rating-count">1 review · design sample</small>
                    @else
                        @php
                            $activeReviews = $product->reviews->where('is_active', true);
                            $activeReviewsCount = $activeReviews->count();
                            $rating = $activeReviewsCount > 0 ? $activeReviews->avg('rating') : 0;
                            $fullStars = floor($rating);
                        @endphp
                        <span class="pdp-rating-summary">
                            <span class="stars" aria-label="{{ number_format($rating, 1) }} out of 5 stars">
                                @for ($i = 0; $i < 5; $i++)
                                    @if ($i < $fullStars || ($i == $fullStars && ($rating - $fullStars) >= 0.5))&#9733;@else&#9734;@endif
                                @endfor
                            </span>
                            <b class="rating-val">{{ number_format($rating, 1) }}</b>
                        </span>
                        <small class="rating-count">{{ number_format($activeReviewsCount) }}
                            {{ \Illuminate\Support\Str::plural('review', $activeReviewsCount) }}</small>
                    @endif
                </a>
            </div>
            @if ($isBrainBoosterProduct)
                <p class="pdp-subtitle">Algal DHA, Brahmi &amp; Shankhpushpi, with essential nutrients.</p>
            @elseif (filled($product->problem_subtitle))
                <p class="pdp-subtitle">{{ $product->problem_subtitle }}</p>
            @endif

            <!-- Price -->
            <div class="price-box">
                <div class="price-row pdp-price-line">
                    <div class="price-now" id="pdpPriceNow">₹{{ number_format($initialPrice, 0) }}</div>
                    @if ($initialComparePrice > $initialPrice)
                        <div class="pdp-mrp"><span>MRP</span><s class="price-old" id="pdpPriceOld">₹{{ number_format($initialComparePrice, 0) }}</s></div>
                        @php $initialDiscount = round((($initialComparePrice - $initialPrice) / $initialComparePrice) * 100); @endphp
                        <div class="price-save" id="pdpPriceSave">Save
                            ₹{{ number_format($initialComparePrice - $initialPrice, 0) }} ({{ $initialDiscount }}% Off)
                        </div>
                    @else
                        <div class="price-old d-none" id="pdpPriceOld"></div>
                        <div class="price-save d-none" id="pdpPriceSave"></div>
                    @endif
                    <div class="price-note">Inclusive of all taxes</div>
                </div>
                <button type="button" class="cashback-row pdp-coins-strip" id="pdpCoinsTrigger" aria-haspopup="dialog" aria-controls="pdpCoinsModal">
                    <svg class="pdp-coins-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="8" cy="15" r="6" stroke="currentColor" stroke-width="1.8" />
                        <path d="M8 11.8v6.4M10 13.2c-.4-.7-1-1-2-1s-1.8.5-1.8 1.3c0 2 3.8.8 3.8 2.8 0 .8-.8 1.4-2 1.4-.9 0-1.7-.4-2.1-1.1M14 3.5a7 7 0 0 1 6.5 6.5M17 3.5h-3.5V7" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                    <b id="pdpCashback">Earn
                        {{ \App\Services\Loyalty\CoinRewardCalculator::forAmount((float) $initialPrice) }} NB
                        Coins on this purchase</b>
                    <svg class="pdp-coins-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="m9 18 6-6-6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </button>
            </div>

            @if (!empty($variantAttributeGroups))
                <div class="pdp-variant-panel" id="pdpVariantPanel">
                    <div class="pdp-variant-groups">
                        @foreach ($variantDisplayGroups as $group)
                            @if ($group['is_static_age'])
                                <div class="variant-block pdp-suitable-age">
                                    <label class="variant-label" for="pdpSuitableAge">Suitable Age</label>
                                    <div class="pdp-variant-select-wrap">
                                        <select id="pdpSuitableAge" class="pdp-variant-select" aria-label="Suitable Age">
                                            <option value="{{ $group['values'][0] }}" selected>{{ $group['values'][0] }}</option>
                                        </select>
                                        <span class="pdp-variant-select-chevron" aria-hidden="true"></span>
                                    </div>
                                </div>
                            @else
                            @php
                                $attributeName = $group['attribute'];
                                $values = $group['values'];
                                $variantSelectId = 'pdpVariant' . $loop->index;
                                $displayAttributeName = $isAgeAttribute($attributeName)
                                    ? 'Suitable Age'
                                    : $attributeName;
                            @endphp
                            <div class="variant-block {{ $isAgeAttribute($attributeName) ? 'pdp-suitable-age' : '' }}">
                                <label class="variant-label" for="{{ $variantSelectId }}">{{ $displayAttributeName }}</label>
                                <div class="pdp-variant-select-wrap">
                                    <select id="{{ $variantSelectId }}" class="pdp-variant-select"
                                        data-pdp-variant-select data-attribute-group="{{ $attributeName }}"
                                        data-attribute="{{ $attributeName }}">
                                        @foreach ($values as $value)
                                            @php
                                                $isSelected = false;
                                                foreach ($initialSelectedAttributes as $k => $v) {
                                                    if (strcasecmp(trim((string) $k), trim((string) $attributeName)) === 0 && strcasecmp(trim((string) $v), trim((string) $value)) === 0) {
                                                        $isSelected = true;
                                                        break;
                                                    }
                                                }
                                                if (!$isSelected && $loop->first) {
                                                    $hasGroupSelection = false;
                                                    foreach ($initialSelectedAttributes as $k => $v) {
                                                        if (strcasecmp(trim((string) $k), trim((string) $attributeName)) === 0) {
                                                            $hasGroupSelection = true;
                                                            break;
                                                        }
                                                    }
                                                    if (!$hasGroupSelection) {
                                                        $isSelected = true;
                                                    }
                                                }
                                            @endphp
                                            <option value="{{ $value }}" @selected($isSelected)>{{ $value }}</option>
                                        @endforeach
                                    </select>
                                    <span class="pdp-variant-select-chevron" aria-hidden="true"></span>
                                </div>
                            </div>
                            @endif
                        @endforeach
                    </div>
                </div>
            @else
                <div class="variant-container">
                    @if ($defFlavour)
                        <div class="variant-block pdp-static-variant">
                            <label class="variant-label" for="pdpStaticFlavour">Flavour</label>
                            <div class="pdp-variant-select-wrap">
                                <select id="pdpStaticFlavour" class="pdp-variant-select" aria-label="Flavour">
                                    <option value="{{ $defFlavour }}" selected>{{ $defFlavour }}</option>
                                </select>
                                <span class="pdp-variant-select-chevron" aria-hidden="true"></span>
                            </div>
                        </div>
                    @endif

                    @if ($defPack)
                        <div class="variant-block pdp-static-variant">
                            <label class="variant-label" for="pdpStaticSize">Size</label>
                            <div class="pdp-variant-select-wrap">
                                <select id="pdpStaticSize" class="pdp-variant-select" aria-label="Size">
                                    <option value="{{ $defPack }}" selected>{{ $defPack }}</option>
                                </select>
                                <span class="pdp-variant-select-chevron" aria-hidden="true"></span>
                            </div>
                        </div>
                    @endif

                    @if ($defAge)
                        <div class="variant-block pdp-static-variant">
                            <label class="variant-label" for="pdpStaticAge">Suitable Age</label>
                            <div class="pdp-variant-select-wrap">
                                <select id="pdpStaticAge" class="pdp-variant-select" aria-label="Suitable Age">
                                    <option value="{{ $defAge }}" selected>{{ $defAge }}</option>
                                </select>
                                <span class="pdp-variant-select-chevron" aria-hidden="true"></span>
                            </div>
                        </div>
                    @endif

                    @if ($product->dosage)
                        <div class="variant-block">
                            <div class="variant-label">Dosage:</div>
                            <div class="variant-row">
                                <div class="vopt active">{{ $product->dosage }}</div>
                            </div>
                        </div>
                    @endif
                </div>
            @endif

            <div class="pdp-coins-modal" id="pdpCoinsModal" hidden aria-hidden="true">
                <div class="pdp-coins-backdrop" data-close-coins-modal></div>
                <section class="pdp-coins-dialog" role="dialog" aria-modal="true" aria-labelledby="pdpCoinsTitle">
                    <div class="pdp-coins-dialog-head">
                        <h2 id="pdpCoinsTitle">A little thank-you from NutriBuddy</h2>
                        <button type="button" class="pdp-coins-close" aria-label="Close rewards details" data-close-coins-modal>×</button>
                    </div>
                    <div class="pdp-coins-reward-card">
                        <svg width="46" height="46" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M13.744 17.736a6 6 0 1 1-7.48-7.48M15 6h1v4m-9.866 4.768.866-.5 2 3.464" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                            <circle cx="16" cy="8" r="6" stroke="currentColor" stroke-width="1.8" />
                        </svg>
                        <strong><span id="pdpCoinsModalAmount">{{ \App\Services\Loyalty\CoinRewardCalculator::forAmount((float) $initialPrice) }}</span> NB Coins</strong>
                        <p>Shown on this <span id="pdpCoinsModalPrice">₹{{ number_format($initialPrice, 0) }}</span> purchase.</p>
                    </div>
                    <p>Earn rewards when you shop. Eligible coins and redemption terms will be shown in your account once the loyalty programme is connected.</p>
                    <p class="pdp-coins-disclaimer">Rewards are illustrative in this preview; no coins are credited to a live account.</p>
                    <button type="button" class="pdp-coins-got-it" data-close-coins-modal>Got it</button>
                </section>
            </div>

            <fieldset class="pdp-purchase-options" id="pdp-purchase-options">
                <legend>How do you want to buy?</legend>
                <label class="pdp-purchase-option selected" data-pdp-purchase-option>
                    <input type="radio" name="pdpPurchaseOption" value="once" checked>
                    <span class="pdp-purchase-copy">
                        <b>One-time purchase</b>
                        <small>{{ $purchaseUnitLabel }}</small>
                    </span>
                    <strong class="pdp-purchase-price" id="pdpOneTimePrice">₹{{ number_format($initialPrice, 0) }}</strong>
                </label>
                <label class="pdp-purchase-option pdp-subscription-option" data-pdp-purchase-option>
                    <input type="radio" name="pdpPurchaseOption" value="subscribe">
                    <span class="pdp-purchase-copy">
                        <b>Subscribe &amp; Save</b>
                        <small>2, 3 or 4 months · Monthly delivery</small>
                    </span>
                    <span class="pdp-subscription-from">
                        <strong>From ₹{{ number_format($lowestSubMonthly, 0) }}<small>/month</small></strong>
                        <small>Lower price from month 2</small>
                    </span>
                    <button type="button" class="pdp-subscription-toggle" id="pdpSubscriptionToggle"
                        aria-label="Toggle subscription plans" aria-controls="pdpSubscriptionPanel" aria-expanded="false">
                        <svg class="pdp-subscription-chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="m6 9 6 6 6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                        </svg>
                    </button>
                </label>
                <div class="pdp-subscription-panel" id="pdpSubscriptionPanel" hidden>
                    <span class="pdp-subscription-chip">Save from month 2 · Cancel anytime</span>
                    <div class="pdp-subscription-plans">
                        @foreach ($subscriptionPlansList as $planItem)
                            <label class="pdp-subscription-plan" data-pdp-subscription-plan data-plan-id="{{ $planItem['id'] }}" data-plan-months="{{ $planItem['months'] }}" data-plan-m1="{{ $planItem['month_1_price'] }}" data-plan-monthly="{{ $planItem['monthly_price'] }}" data-plan-total="{{ $planItem['total'] }}" data-plan-saving="{{ $planItem['saving'] }}">
                                <input type="radio" name="pdpSubscriptionPlan" value="{{ $planItem['id'] }}" data-months="{{ $planItem['months'] }}">
                                <span class="pdp-plan-copy">
                                    <span class="pdp-plan-heading">
                                        <b>{{ $planItem['months'] }} months</b>
                                        @if ($planItem['badge'])
                                            <span class="pdp-plan-tag {{ strtolower($planItem['badge']) === 'best value' ? 'pdp-plan-best' : 'pdp-plan-recommended' }}">{{ $planItem['badge'] }}</span>
                                        @endif
                                        <strong>₹{{ number_format($planItem['monthly_price'], 0) }}<small>/month</small></strong>
                                    </span>
                                    <small>₹{{ number_format($planItem['month_1_price'], 0) }} today, then ₹{{ number_format($planItem['monthly_price'], 0) }}/month</small>
                                    <span class="pdp-plan-badges">
                                        @if ($planItem['saving'] > 0)
                                            <span class="pdp-plan-save">Save ₹{{ number_format($planItem['saving'], 0) }} vs. MRP</span>
                                        @endif
                                        @if ($planItem['free_gift'])
                                            <span class="pdp-plan-gift">
                                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                                    <path d="M3 9h18v12H3zM2 5h20v4H2zM12 5v16m0-16H7.5a2.5 2.5 0 1 1 2.5-2.5C10 4 12 5 12 5Zm0 0h4.5A2.5 2.5 0 1 0 14 2.5C14 4 12 5 12 5Z" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" />
                                                </svg>
                                                {{ $planItem['free_gift'] }}
                                            </span>
                                        @endif
                                    </span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    <div class="pdp-subscription-summary" id="pdpSubscriptionSummary" hidden aria-live="polite">
                        <div class="pdp-subscription-summary-head">
                            <strong>Your payment plan</strong>
                            <small data-plan-deliveries></small>
                        </div>
                        <div class="pdp-subscription-summary-rows">
                            <div data-plan-row="1"><span>Month 1 (today)</span><strong>₹649</strong></div>
                            <div data-plan-row="2"><span>Month 2</span><strong data-plan-month-2></strong></div>
                            <div data-plan-row="3"><span>Month 3</span><strong data-plan-month-3></strong></div>
                            <div data-plan-row="4"><span>Month 4</span><strong data-plan-month-4></strong></div>
                        </div>
                        <div class="pdp-subscription-summary-total">
                            <strong>Plan total</strong>
                            <strong data-plan-total></strong>
                        </div>
                        <strong class="pdp-subscription-summary-saving" data-plan-saving></strong>
                        <p>One payment each month · UPI or card autopay. Pause or cancel future deliveries anytime.</p>
                        <small>Product payments shown. Delivery fees and eligible offers appear at checkout.</small>
                    </div>
                </div>
            </fieldset>

            @php
                $rawProductTags = $product->tags;
                if (is_string($rawProductTags)) {
                    $rawProductTags = array_map(function ($item) {
                        preg_match('/^([\x{1F300}-\x{1F9FF}\x{2600}-\x{26FF}\x{2700}-\x{27BF}])?\s*(.*)$/u', trim((string) $item), $m);
                        return ['icon' => $m[1] ?? '', 'text' => $m[2] ?? trim((string) $item)];
                    }, array_filter(array_map('trim', explode(',', $rawProductTags))));
                }

                $pdpFeatures = collect(is_array($rawProductTags) ? $rawProductTags : [])
                    ->map(function ($tag) {
                        if (is_string($tag)) {
                            return ['icon' => '', 'text' => trim($tag)];
                        }
                        if (! is_array($tag)) {
                            return null;
                        }

                        return [
                            'icon' => trim((string) ($tag['icon'] ?? '')),
                            'text' => trim((string) ($tag['text'] ?? '')),
                        ];
                    })
                    ->filter(fn ($tag) => is_array($tag) && $tag['text'] !== '')
                    ->values();
            @endphp

            @if ($pdpFeatures->isNotEmpty())
                <section class="pdp-reference-features" aria-label="Product features">
                    @foreach ($pdpFeatures as $featureTag)
                        @php
                            $featureIconUrl = \App\Models\Product::resolveImageUrl($featureTag['icon']);
                        @endphp
                        <div class="pdp-reference-feature">
                            <span class="pdp-reference-feature-icon">
                                @if ($featureIconUrl)
                                    <img src="{{ $featureIconUrl }}" alt="{{ $featureTag['text'] }}" class="pdp-reference-feature-img" loading="lazy">
                                @elseif ($featureTag['icon'] !== '')
                                    <span class="pdp-reference-feature-emoji" aria-hidden="true">{{ $featureTag['icon'] }}</span>
                                @else
                                    <svg viewBox="0 0 24 24" aria-hidden="true">
                                        <path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8c0 5.5-4.78 10-10 10Z" />
                                        <path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12" />
                                    </svg>
                                @endif
                            </span>
                            <span>{{ $featureTag['text'] }}</span>
                        </div>
                    @endforeach
                </section>
            @endif
            <!-- Quick Specs: Pack Size & Age -->
            <!-- <div class="pdp-specs-row" style="display:flex;gap:20px;margin: 20px 0;padding:15px;background:#f9f9f9;border-radius:12px;border:1px solid #eee;">
                                                    <div class="spec-item">
                                                        <div style="font-size:.72rem;color:#888;text-transform:uppercase;font-weight:800;margin-bottom:4px;letter-spacing:0.5px;">Pack Size</div>
                                                        <div id="pdpPackSize" style="font-size:1.05rem;color:var(--dk);font-weight:800">{{ $defPack }}</div>
                                                    </div>
                                                    <div style="width:1px;background:#ddd"></div>
                                                    <div class="spec-item">
                                                        <div style="font-size:.72rem;color:#888;text-transform:uppercase;font-weight:800;margin-bottom:4px;letter-spacing:0.5px;">Age Group</div>
                                                        <div id="pdpAgeGroup" style="font-size:1.05rem;color:var(--dk);font-weight:800">{{ $defAge }}</div>
                                                    </div>
                                                </div> -->


            <!-- Action Row (Quantity, Add to Cart, Buy Now) -->
            <div class="pdp-action-row">
                <!-- Quantity Selector -->
                <div class="pdp-qty-wrap">
                    <div class="variant-label">QUANTITY:</div>
                    <div class="pdp-qty-row">
                        <button type="button" class="qty-btn" id="pdpQtyMinus">−</button>
                        <input type="number" id="pdpQtyVal" value="1" min="1" readonly>
                        <button type="button" class="qty-btn" id="pdpQtyPlus">+</button>
                    </div>
                </div>

                <!-- CTAs -->
                <button type="button" class="btn-cart" id="pdpAddToCartBtn" onclick="handleAddToCart('{{ $product->id }}', this)">Add to Cart</button>
                <button type="button" class="btn-buy" id="pdpBuyNowBtn" onclick="handleBuyNow('{{ $product->id }}', this)">Buy Now</button>
            </div>

            <button type="button" class="pdp-subscription-cta" id="pdpSubscriptionCta" hidden>
                Start my subscription · ₹649 today
            </button>

            <div class="pdp-offers-delivery">
                <div class="pdp-multi-buy-offer">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M20.59 13.41 11 3.83V3H4v7h.83l9.58 9.59a2 2 0 0 0 2.83 0l3.35-3.35a2 2 0 0 0 0-2.83Z" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                        <circle cx="7.5" cy="6.5" r=".8" fill="currentColor" />
                    </svg>
                    <span>
                        <b>Buy 2: save 5% · Buy 3+: save 10%</b>
                        <small>Individual items · best eligible offer applied in cart</small>
                    </span>
                </div>

                <button type="button" class="pdp-coupon-offer" id="pdpCouponTrigger" aria-haspopup="dialog" aria-controls="pdpCouponModal">
                    <svg width="25" height="25" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="M20.59 13.41 11 3.83V3H4v7h.83l9.58 9.59a2 2 0 0 0 2.83 0l3.35-3.35a2 2 0 0 0 0-2.83Z" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" />
                        <circle cx="7.5" cy="6.5" r=".8" fill="currentColor" />
                    </svg>
                    <span>
                        <b>Available Coupons</b>
                        <small>Check eligible offers at checkout</small>
                    </span>
                    <svg class="pdp-coupon-chevron" width="19" height="19" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <path d="m9 18 6-6-6-6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                    </svg>
                </button>

                <div class="pdp-shipping-info">
                    <span>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M3 7h11v11H3zM14 10h4l3 3v5h-7z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" />
                            <circle cx="7.5" cy="18" r="2" fill="#fff" stroke="currentColor" stroke-width="1.8" />
                            <circle cx="17.5" cy="18" r="2" fill="#fff" stroke="currentColor" stroke-width="1.8" />
                        </svg>
                        Free shipping ₹500+
                    </span>
                    <span>COD Available</span>
                </div>

                <p class="pdp-delivery-estimate">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <rect x="3" y="5" width="18" height="16" rx="2" stroke="currentColor" stroke-width="1.8" />
                        <path d="M16 3v4M8 3v4M3 10h18" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" />
                    </svg>
                    <span>Estimated delivery between <b>17 November – 19 November.</b></span>
                </p>
            </div>

            <section class="pdp-accordion-section" aria-label="Product information">
                <div class="pdp-accordions">
                    @if (!empty($product->accordion_tabs) && is_array($product->accordion_tabs))
                        @foreach ($product->accordion_tabs as $index => $tab)
                            @if (!empty(trim((string) ($tab['title'] ?? ''))))
                                <details class="pdp-accordion" name="pdp-info-accordion">
                                    <summary>{{ $tab['title'] }}</summary>
                                    <div class="pdp-accordion-content">
                                        {!! \App\Support\HtmlSanitizer::clean($tab['content'] ?? '') !!}
                                    </div>
                                </details>
                            @endif
                        @endforeach
                    @else
                        <details class="pdp-accordion" name="pdp-info-accordion">
                            <summary>Product description</summary>
                            <div class="pdp-accordion-content">
                                @if (!empty(trim((string) ($product->description ?? ''))))
                                    {!! \App\Support\HtmlSanitizer::clean($product->description) !!}
                                @else
                                    <p>{{ $product->short_description ?: $product->name }}</p>
                                @endif
                            </div>
                        </details>
                        <details class="pdp-accordion" name="pdp-info-accordion">
                            <summary>What’s inside?</summary>
                            <div class="pdp-accordion-content">
                                @if ($product->ingredients->isNotEmpty())
                                    <ul>
                                        @foreach ($product->ingredients as $ingredient)
                                            <li>{{ $ingredient->main_heading ?: $ingredient->short_heading }}</li>
                                        @endforeach
                                    </ul>
                                @else
                                    <p>Made with carefully selected ingredients for your daily wellness routine.</p>
                                @endif
                            </div>
                        </details>
                        <details class="pdp-accordion" name="pdp-info-accordion">
                            <summary>How do I use it?</summary>
                            <div class="pdp-accordion-content">
                                <p>{{ $product->dosage ?: 'Follow the serving instructions printed on the product pack. For children, use under adult supervision.' }}</p>
                                @if ($product->routine)
                                    <p>{{ $product->routine }}</p>
                                @endif
                            </div>
                        </details>
                        <details class="pdp-accordion" name="pdp-info-accordion">
                            <summary>How does Subscribe &amp; Save work?</summary>
                            <div class="pdp-accordion-content">
                                <p>Choose a 2, 3, or 4 month plan for monthly delivery. Your first box is charged at the one-time price; the lower plan price applies from month 2. You can cancel anytime.</p>
                            </div>
                        </details>
                        <details class="pdp-accordion" name="pdp-info-accordion">
                            <summary>What are the shipping and return policies?</summary>
                            <div class="pdp-accordion-content">
                                <p>Free shipping is available on orders of ₹1,000 or more. Cash on delivery is available where serviceable. Delivery dates depend on your location.</p>
                                <p>For return or damage assistance, contact NutriBuddy support with your order details and product photos.</p>
                            </div>
                        </details>
                    @endif
                </div>
            </section>

            <div class="pdp-coins-modal" id="pdpCouponModal" hidden aria-hidden="true">
                <div class="pdp-coins-backdrop" data-close-coupon-modal></div>
                <section class="pdp-coins-dialog pdp-coupon-dialog" role="dialog" aria-modal="true" aria-labelledby="pdpCouponTitle">
                    <div class="pdp-coins-dialog-head">
                        <h2 id="pdpCouponTitle">A little extra, on us</h2>
                        <button type="button" class="pdp-coins-close" aria-label="Close coupon details" data-close-coupon-modal>×</button>
                    </div>
                    <div class="pdp-coupon-modal-card">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M20.59 13.41 11 3.83V3H4v7h.83l9.58 9.59a2 2 0 0 0 2.83 0l3.35-3.35a2 2 0 0 0 0-2.83Z" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" />
                            <circle cx="7.5" cy="6.5" r=".8" fill="currentColor" />
                        </svg>
                        <div class="pdp-coupon-modal-copy">
                            <h3>Extra 5% off prepaid orders</h3>
                            <p>Select prepaid payment in checkout to use this offer.</p>
                            <b>PREPAID5</b>
                        </div>
                        <button type="button" class="pdp-coupon-apply" data-close-coupon-modal>Apply</button>
                    </div>
                    <div class="pdp-coupon-modal-card">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M3 7h11v11H3zM14 10h4l3 3v5h-7z" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" />
                            <circle cx="7.5" cy="18" r="2" fill="#fff" stroke="currentColor" stroke-width="1.8" />
                            <circle cx="17.5" cy="18" r="2" fill="#fff" stroke="currentColor" stroke-width="1.8" />
                        </svg>
                        <div class="pdp-coupon-modal-copy">
                            <h3>Free shipping on ₹1,000+</h3>
                            <p>Automatically applied when your cart qualifies.</p>
                        </div>
                    </div>
                    <p class="pdp-coupon-modal-note">Preview offers. Final eligibility and stacking rules are confirmed by the store.</p>
                </section>
            </div>

        </div>
    </div>
    <!-- ══ PEDIATRICIAN VIDEO ══ -->
    <section class="doc-section reveal">
        <div style="max-width:1100px;margin:0 auto;">
            <span class="sec-eye">Expert Endorsement</span>
            <h2 class="sec-title">What <span class="acc">Pediatricians</span> Say</h2>
            <p class="sec-sub" style="color:rgba(255,255,255,.5)">50+ certified pediatricians and nutritionists recommend
                NutriBuddy to their own patients and families.</p>
            <div class="doc-grid">
                <div>
                    <div class="doc-video-wrap">
                        <div class="doc-play">▶</div>
                        <div class="doc-video-label">Dr. Anita Nair — Pediatrician, Bangalore<br>Watch her recommendation
                            (2 min)
                        </div>
                    </div>
                    <div style="margin-top:16px;display:flex;gap:20px;justify-content:center;">
                        <div style="text-align:center;">
                            <div style="font-family:'Fredoka One',cursive;font-size:1.8rem;color:var(--pk)">50+</div>
                            <div style="color:rgba(255,255,255,.5);font-size:.78rem">Pediatricians</div>
                        </div>
                        <div style="text-align:center;">
                            <div style="font-family:'Fredoka One',cursive;font-size:1.8rem;color:var(--ye)">3 Yrs</div>
                            <div style="color:rgba(255,255,255,.5);font-size:.78rem">R&D Per Product</div>
                        </div>
                        <div style="text-align:center;">
                            <div style="font-family:'Fredoka One',cursive;font-size:1.8rem;color:var(--mn)">10K+</div>
                            <div style="color:rgba(255,255,255,.5);font-size:.78rem">Happy Families</div>
                        </div>
                    </div>
                </div>
                <div class="doc-info">
                    <div class="doc-card">
                        <div class="doc-name">Dr. Anita Nair</div>
                        <div class="doc-cred">MBBS, DCH · Pediatrician, Bangalore · 18 yrs experience</div>
                        <div class="doc-quote">As a pediatrician, I'm very selective about what I recommend. NutriBuddy's
                            completely
                            transparent formulas and third-party testing give me total confidence to recommend it to my
                            patients.
                        </div>
                    </div>
                    <div class="doc-card">
                        <div class="doc-name">Dr. Rajesh Kapoor</div>
                        <div class="doc-cred">MD Pediatrics · AIIMS Alumni · Delhi</div>
                        <div class="doc-quote">The KSM-66® Ashwagandha dosage is clinically appropriate and the
                            bioavailability of
                            their Zinc Bisglycinate is genuinely impressive. This is science-backed, not just marketing.
                        </div>
                    </div>
                    <div class="doc-card">
                        <div class="doc-name">Dt. Meena Iyer</div>
                        <div class="doc-cred">Certified Pediatric Nutritionist · Chennai</div>
                        <div class="doc-quote">I give it to my own children. The natural fruit extracts, zero artificial
                            additives,
                            and the Ayurvedic formulation align perfectly with what I recommend to every family I counsel.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ════════════════════════════════════════════════
                             PDP PROMO BANNER SECTION
    ════════════════════════════════════════════════ -->
    @if (!empty($product->banner_image))
    <section class="pdp-promo-banner-section" aria-label="Product showcase banner">
        <div class="pdp-promo-banner-wrap">
            <div class="pdp-promo-banner-media">
                <img
                    src="{{ $problemSolutionAsset($product->banner_image) }}"
                    alt="{{ $product->name }} banner"
                    class="pdp-promo-banner-img"
                    loading="lazy">
            </div>
            <div class="pdp-promo-banner-actions">
                <a class="pdp-promo-banner-button pdp-promo-banner-button-broadcast" href="{{ route('broadcast') }}">Podcast</a>
                <a class="pdp-promo-banner-button" href="{{ route('diet_chart') }}">Diet Chart</a>
            </div>
        </div>
    </section>
    @endif

    <!-- ════════════════════════════════════════════════
                                                 NUTRIBUDDY INGREDIENT SECTION
                                            ════════════════════════════════════════════════ -->
    @if ($product->ingredients->isNotEmpty())
        <section id="nb-ingredients">

            <!-- Mesh BG -->
            <div class="nb-mesh">
                <div class="nb-blob nb-blob-1"></div>
                <div class="nb-blob nb-blob-2"></div>
                <div class="nb-blob nb-blob-3"></div>
                <div class="nb-blob nb-blob-4"></div>
                <!-- Stars -->
                <div class="nb-star" style="width:3px;height:3px;top:12%;left:8%;--dur:5s;--del:0s"></div>
                <div class="nb-star" style="width:4px;height:4px;top:28%;left:22%;--dur:7s;--del:1s"></div>
                <div class="nb-star" style="width:2px;height:2px;top:55%;left:75%;--dur:4s;--del:.5s"></div>
                <div class="nb-star" style="width:5px;height:5px;top:78%;left:90%;--dur:8s;--del:2s"></div>
                <div class="nb-star" style="width:3px;height:3px;top:40%;left:5%;--dur:6s;--del:1.5s"></div>
                <div class="nb-star" style="width:4px;height:4px;top:90%;left:40%;--dur:5s;--del:3s"></div>
                <div class="nb-star" style="width:2px;height:2px;top:18%;left:88%;--dur:9s;--del:.8s"></div>
                <div class="nb-star" style="width:3px;height:3px;top:65%;left:52%;--dur:6s;--del:2.5s"></div>
            </div>

            <!-- ── Header ── -->
            <div class="nb-ing-header">
                @if (filled($product->ingredients_heading))
                    <div class="nb-eyebrow">{{ $product->ingredients_heading }}</div>
                @endif
                @if (filled($product->ingredients_title))
                    <h2 class="nb-ing-title">{!! \App\Support\HtmlSanitizer::clean($product->ingredients_title) !!}</h2>
                @endif
                @if (filled($product->ingredients_subtitle))
                    <p class="nb-ing-sub">{{ $product->ingredients_subtitle }}</p>
                @endif
            </div>

            <!-- ── Category Filter (desktop) ── -->
            @php
                $productIngredients = $product->ingredients ?? collect();

                // Build ingredient items for JS
                $ingredientItems = $productIngredients
                    ->map(function ($ing) {
                        return [
                            'id' => $ing->id,
                            'name' => $ing->main_heading,
                            'shortName' => $ing->short_heading,
                            'cat' => \Illuminate\Support\Str::slug($ing->category->name ?? 'general'),
                            'catLabel' => $ing->category->name ?? 'General',
                            'image' => $ing->icon_path && \Illuminate\Support\Facades\Storage::disk('public')->exists($ing->icon_path)
                                ? route('storage.public', ['path' => $ing->icon_path])
                                : asset('img/gradient1.webp'),
                            'latin' => $ing->dosage_heading_one ?? '',
                            'dosage' => $ing->dosage_heading_two ?? '',
                            'desc' => $ing->description ?? '',
                            'benefits' => $ing->benefits->pluck('heading')->toArray(),
                        ];
                    })
                    ->values();

            @endphp
            <div class="nb-ingredient-nav" aria-label="Browse ingredients">
                <button class="nb-ing-arrow" type="button" data-nb-scroll="-1" aria-label="Previous ingredients">‹</button>
                <div class="nb-list-scroll" id="nbList" role="tablist" aria-label="Ingredients"></div>
                <button class="nb-ing-arrow" type="button" data-nb-scroll="1" aria-label="Next ingredients">›</button>
            </div>

            <!-- ── Mobile Accordion Cards ── -->
            <div class="nb-mob-cards" id="nbMobCards"></div>

            <!-- ── Desktop: Two-column layout ── -->
            <div class="nb-ing-body">

                <div class="nb-detail-wrap">
                    <div class="nb-detail-empty" id="nbDetailEmpty">
                        <div class="nb-empty-ico">🔬</div>
                        <h3>Select an Ingredient</h3>
                        <p>Click any ingredient from the list on the left to discover its story, benefits, and why we chose
                            it
                            for
                            your child.</p>
                    </div>
                    <div id="nbDetailCards">
                        <!-- Rendered by JS -->
                    </div>
                </div>
            </div><!-- /nb-ing-body -->

            <!-- ── Summary Bar ── -->
            <script id="nbIngredientsData" type="application/json">@json($ingredientItems)</script>

        </section>
    @endif
    <!-- end ingredients -->
    <!-- ══ HOW IT TRANSFORMS ══ -->
    @if ($hasTransformContent)
    <section class="section-wrap transform-section reveal">
        <div style="max-width:1200px;margin:0 auto;">
            <span class="sec-eye">Real Results</span>
            <h2 class="sec-title">Watch Your Child <span class="acc">Transform</span></h2>
            @if ($transformDescription !== '')
                <p class="sec-sub">{{ $transformDescription }}</p>
            @endif
            @php
                $beforeImg = $problemSolutionAsset($transformBeforeImagePath);
                $afterImg = $problemSolutionAsset($transformAfterImagePath);
                $hasBeforeAfterSlider = $beforeImg !== '' && $afterImg !== '';
            @endphp
            <div class="transform-grid">
                @if ($hasBeforeAfterSlider)
                <figure class="transform-visual pdp-before-after" style="--split: 50%">
                    <img class="pdp-before-after-image pdp-before-after-after"
                        src="{{ $afterImg }}"
                        alt="{{ trim($transformAfterLabel . ' ' . $transformAfterSublabel) }}" loading="lazy" decoding="async">
                    <img class="pdp-before-after-image pdp-before-after-before"
                        src="{{ $beforeImg }}"
                        alt="{{ trim($transformBeforeLabel . ' ' . $transformBeforeSublabel) }}" loading="lazy" decoding="async">
                    @if ($transformBeforeLabel !== '' || $transformBeforeSublabel !== '')
                        <span class="pdp-before-after-label pdp-before-label">{{ $transformBeforeLabel }}@if ($transformBeforeSublabel !== '')<small>{{ $transformBeforeSublabel }}</small>@endif</span>
                    @endif
                    @if ($transformAfterLabel !== '' || $transformAfterSublabel !== '')
                        <span class="pdp-before-after-label pdp-after-label">{{ $transformAfterLabel }}@if ($transformAfterSublabel !== '')<small>{{ $transformAfterSublabel }}</small>@endif</span>
                    @endif
                    <span class="pdp-before-after-divider" aria-hidden="true"><span>← →</span></span>
                    <input type="range" min="0" max="100" value="50"
                        aria-label="Reveal before and after routine images"
                        aria-valuetext="50% of before image visible"
                        oninput="this.closest('.pdp-before-after').style.setProperty('--split', this.value + '%'); this.setAttribute('aria-valuetext', this.value + '% of before image visible')">
                    <figcaption class="pdp-before-after-hint">Drag to explore</figcaption>
                </figure>
                @endif
                @if ($transformResults !== [])
                <div class="transform-list">
                    @foreach ($transformResults as $index => $result)
                        @php
                            $resultImage = $problemSolutionAsset($result['image'] ?? null);
                            $resultTitle = trim((string) ($result['title'] ?? ''));
                            $resultDescription = trim((string) ($result['description'] ?? ''));
                            $resultWeek = trim((string) ($result['week'] ?? ''));
                            $resultColor = $transformColors[$index % count($transformColors)];
                        @endphp
                        <div class="tr-item">
                            @if ($resultImage !== '')
                                <div class="tr-icon" style="background:{{ $resultColor }}">
                                    <img src="{{ $resultImage }}" alt="{{ $resultTitle }}" loading="lazy" decoding="async">
                                </div>
                            @endif
                            @if ($resultTitle !== '' || $resultDescription !== '' || $resultWeek !== '')
                            <div class="tr-body">
                                @if ($resultTitle !== '')<div class="tr-title">{{ $resultTitle }}</div>@endif
                                @if ($resultDescription !== '')<div class="tr-desc">{{ $resultDescription }}</div>@endif
                                @if ($resultWeek !== '')
                                    <div class="tr-week">{{ $resultWeek }}</div>
                                @endif
                            </div>
                            @endif
                        </div>
                    @endforeach
                </div>
                @endif
            </div>
        </div>
    </section>
    @endif

    <!--  -->
    <!-- ══════════════════════════════
                                                 FEATURES — NO GELATIN etc.
                                            ══════════════════════════════ -->
    @php
        $featuresHeading = trim((string) ($product->features_heading ?? ''));
        $featuresTitle = trim((string) ($product->features_title ?? ''));
        $featuresSubtitle = trim((string) ($product->features_subtitle ?? ''));
        $featuresItems = collect(is_array($product->features_items) ? $product->features_items : [])
            ->filter(fn ($item) => is_array($item) && collect(['icon', 'title', 'description'])
                ->contains(fn ($field) => trim((string) ($item[$field] ?? '')) !== ''))
            ->values()
            ->all();
        $comparisonTitle = trim((string) ($product->features_comparison_title ?? ''));
        $comparisonRows = collect(is_array($product->features_comparison_rows) ? $product->features_comparison_rows : [])
            ->filter(fn ($row) => is_array($row) && collect(['feature', 'us', 'others'])
                ->contains(fn ($field) => trim((string) ($row[$field] ?? '')) !== ''))
            ->values()
            ->all();

        $featureItemBgColors = ['var(--mnl)', 'var(--pkl)', 'var(--yel)'];
        $featuresHeading = trim((string) ($product->features_heading ?? ''));
        $featuresTitle = trim((string) ($product->features_title ?? ''));
        $featuresSubtitle = trim((string) ($product->features_subtitle ?? ''));
        $featuresItems = collect(is_array($product->features_items) ? $product->features_items : [])
            ->filter(fn ($item) => is_array($item) && collect(['icon', 'title', 'description'])
                ->contains(fn ($field) => trim((string) ($item[$field] ?? '')) !== ''))
            ->values()
            ->all();
        $comparisonTitle = trim((string) ($product->features_comparison_title ?? ''));
        $comparisonRows = collect(is_array($product->features_comparison_rows) ? $product->features_comparison_rows : [])
            ->filter(fn ($row) => is_array($row) && collect(['feature', 'us', 'others'])
                ->contains(fn ($field) => trim((string) ($row[$field] ?? '')) !== ''))
            ->values()
            ->all();
        $hasFeaturesContent = $featuresHeading !== ''
            || $featuresTitle !== ''
            || $featuresSubtitle !== ''
            || $featuresItems !== []
            || $comparisonTitle !== ''
            || $comparisonRows !== [];
    @endphp

    @if ($hasFeaturesContent)
    <section class="features-section reveal" id="features">
        <div class="feat-inner">
            <div class="feat-layout">
                <div>
                    @if ($featuresHeading !== '')<span class="sec-eye">{{ $featuresHeading }}</span>@endif
                    @if ($featuresTitle !== '')<h2 class="feat-title">{!! \App\Support\HtmlSanitizer::clean($featuresTitle) !!}</h2>@endif
                    @if ($featuresSubtitle !== '')<p class="feat-sub">{{ $featuresSubtitle }}</p>@endif
                    @if ($featuresItems !== [])
                    <div class="feat-list">
                        @foreach ($featuresItems as $fIndex => $fItem)
                            @php
                                $fIconUrl = $problemSolutionAsset($fItem['icon'] ?? null);
                                $fTitle = trim((string) ($fItem['title'] ?? ''));
                                $fDescription = trim((string) ($fItem['description'] ?? ''));
                                $fBgColor = $featureItemBgColors[$fIndex % count($featureItemBgColors)];
                            @endphp
                            <div class="feat-item">
                                @if ($fIconUrl !== '')
                                    <div class="feat-item-icon" style="background:{{ $fBgColor }}"><img src="{{ $fIconUrl }}" alt="{{ $fTitle }}" loading="lazy" decoding="async"></div>
                                @endif
                                @if ($fTitle !== '' || $fDescription !== '')
                                    <div>
                                        @if ($fTitle !== '')<div class="feat-item-title">{{ $fTitle }}</div>@endif
                                        @if ($fDescription !== '')<div class="feat-item-desc">{{ $fDescription }}</div>@endif
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                    @endif
                </div>

                <!-- Comparison Table -->
                @if ($comparisonTitle !== '' || $comparisonRows !== [])
                <div class="comparison-box">
                    @if ($comparisonTitle !== '')<div class="comp-title">{{ $comparisonTitle }}</div>@endif
                    @if ($comparisonRows !== [])
                    <table class="comp-table">
                        <thead>
                            <tr>
                                <th></th>
                                <th class="comp-us-head">NutriBuddy</th>
                                <th style="color:#aaa">Others</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($comparisonRows as $rIndex => $cRow)
                                @php
                                    $isUsHighlighted = $rIndex % 2 === 0;
                                    $usVal = strtolower(trim((string) ($cRow['us'] ?? '')));
                                    $otherVal = strtolower(trim((string) ($cRow['others'] ?? '')));
                                @endphp
                                <tr class="{{ $isUsHighlighted ? 'comp-us' : '' }}">
                                    <td>{{ $cRow['feature'] ?? '' }}</td>
                                    <td class="{{ ! $isUsHighlighted ? 'comp-us' : '' }}" {!! $usVal === '~₹20' ? 'style="color:var(--mn);font-weight:800"' : '' !!}>
                                        @if (in_array($usVal, ['yes', '1', 'true', '✓', 'check']))
                                            <span class="check">✓</span>
                                        @elseif (in_array($usVal, ['no', '0', 'false', '✗', 'cross']))
                                            <span class="cross">✗</span>
                                        @else
                                            {{ $cRow['us'] ?? '' }}
                                        @endif
                                    </td>
                                    <td>
                                        @if (in_array($otherVal, ['yes', '1', 'true', '✓', 'check']))
                                            <span class="check">✓</span>
                                        @elseif (in_array($otherVal, ['no', '0', 'false', '✗', 'cross']))
                                            <span class="cross">✗</span>
                                        @else
                                            {{ $cRow['others'] ?? '' }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                    @endif
                </div>
                @endif
            </div>
        </div>
    </section>
    @endif

    <!-- SECTION -->
    <section class="ps-section ps-problems-section">
        <div class="ps-inner">

            @php
                $problemCards = is_array($product->problem_cards) ? $product->problem_cards : [];
                if (empty($problemCards) && $isBrainBoosterProduct) {
                    $problemCards = [
                        ['title' => 'Everyday meals, changing needs', 'description' => 'A varied diet is the foundation. Some children may need additional nutritional support.', 'icon' => 'img/child-iamges.png'],
                        ['title' => 'Picky eating, familiar favourites', 'description' => 'A limited variety of foods can make it harder to cover every nutrient.', 'icon' => 'img/bread1.png'],
                        ['title' => 'Busy days, busy families', 'description' => 'Simple, consistent routines can help make daily nutrition easier.', 'icon' => 'img/BUSY-P.jpg'],
                        ['title' => 'More screens, less outdoor play', 'description' => 'Active play, enough sleep and a balanced diet belong in every child’s routine.', 'icon' => 'img/boy.png'],
                    ];
                }
            @endphp

            @if(count($problemCards) > 0)
            <!-- HEADER -->
            <div class="ps-header reveal">
                <div class="eyebrow">{{ $product->problem_heading ?? ($isBrainBoosterProduct ? 'THE REAL PICTURE' : 'The Real Picture') }}</div>
                <h2 class="ps-title">{!! \App\Support\HtmlSanitizer::clean($product->problem_title ?? ($isBrainBoosterProduct ? 'Real-life challenges.<br><span class="acc">Thoughtful daily support.</span>' : 'Kids Face <span class="acc">Real Problems</span> <br>We Built a <span class="acc2">Real Solution</span>')) !!}</h2>
                <p class="ps-sub">{{ $product->problem_subtitle ?? "Today's kids miss out on essential nutrition every day. We see the gap — and we've closed it." }}</p>
            </div>
            <div class="problem-grid">
                @php
                    // CSS classes mapped exactly to what the original design had
                    $pcClasses = ['pc1', 'pc2', 'pc3', 'pc1'];
                    $dClasses = ['d1', 'd2', 'd3', 'd1'];
                @endphp
                @foreach($problemCards as $index => $card)
                    @if(!empty($card['title']) || !empty($card['description']) || !empty($card['icon']))
                    @php
                        $iconUrl = !empty($card['icon']) ? $problemSolutionAsset($card['icon']) : '';
                    @endphp
                    <div class="prob-card {{ $pcClasses[$index % 4] }} reveal {{ $dClasses[$index % 4] }}">
                        <div class="prob-icon pi{{ $index + 1 }}">
                            @if($iconUrl)
                                <img src="{{ $iconUrl }}" alt="{{ $card['title'] }}" loading="lazy" decoding="async">
                            @endif
                        </div>
                        <div class="prob-name">{{ $card['title'] }}</div>
                        <p class="prob-text">{{ $card['description'] }}</p>
                    </div>
                    @endif
                @endforeach
            </div>
            @endif

        </div>

    @php
        $formulaEyebrow = $product->formula_eyebrow ?: 'Meet your nutrition buddy';
        $formulaHeading = $product->formula_heading ?: 'Little gummy. <em>Thoughtful formula.</em>';
        $formulaSubheading = $product->formula_subheading ?: ($product->name ?? 'Brain Booster Gummies');
        $formulaTag = $product->formula_tag ?: 'Ayurveda + nutraceutical';

        $computeDefaultBgWord = function ($productModel, $isBrain) {
            if ($isBrain) {
                return 'BRAIN';
            }
            $name = trim((string) ($productModel->name ?? ''));
            if ($name === '') {
                return 'NUTRI';
            }
            $lower = strtolower($name);
            if (str_contains($lower, 'immunity')) {
                return 'IMMUNE';
            }
            if (str_contains($lower, 'kadha')) {
                return 'KADHA';
            }
            if (str_contains($lower, 'calcium')) {
                return 'CALCIUM';
            }
            if (str_contains($lower, 'sleep')) {
                return 'SLEEP';
            }
            if (str_contains($lower, 'vitamin')) {
                return 'VITAMIN';
            }
            $words = preg_split('/\s+/', $name);
            foreach ($words as $w) {
                $clean = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $w));
                if ($clean !== '' && ! in_array($clean, ['NUTRIBUDDY', 'KIDS', 'THE', 'ORGANIC', 'SUPER', 'GUMMIES', 'GUMMY', 'PACK', 'COMBO'])) {
                    return mb_substr($clean, 0, 10);
                }
            }
            return 'NUTRI';
        };

        $formulaBgWord = $product->formula_bg_word ?: $computeDefaultBgWord($product, $isBrainBoosterProduct);
        $formulaHeroImg = $problemSolutionAsset($product->formula_image, 'assets/brain/hero-reveal.webp');

        $statLeftNum = $product->formula_stat_left_num ?: '2';
        $statLeftTitle = $product->formula_stat_left_title ?: 'Ayurvedic botanicals';
        $statLeftSub = $product->formula_stat_left_sub ?: 'Brahmi & Shankhpushpi';

        $statRightNum = $product->formula_stat_right_num ?: '20 mg';
        $statRightTitle = $product->formula_stat_right_title ?: 'algal DHA';
        $statRightSub = $product->formula_stat_right_sub ?: 'in every gummy';

        $defaultFormulaBadges = ['No preservatives', 'No added colours', 'No refined sugar', '100% vegetarian'];
        $productFormulaBadges = is_array($product->formula_badges) && count($product->formula_badges) > 0 ? $product->formula_badges : $defaultFormulaBadges;

        $formulaCaption = $product->formula_caption ?: 'To complement a varied diet, when supplementation is needed.';
        $formulaBtnPrimaryText = $product->formula_button_primary_text ?: 'Choose your plan';
        $formulaBtnPrimaryUrl = $product->formula_button_primary_url ?: '#pdpAddToCartBtn';
        $formulaBtnSecondaryText = $product->formula_button_secondary_text ?: 'Explore ingredients';
        $formulaBtnSecondaryUrl = $product->formula_button_secondary_url ?: '#nb-ingredients';
        $formulaFootnote = $product->formula_footnote ?: 'One-time purchase or Subscribe & Save';

        $formulaBadgeSvgs = [
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M9 3h6m-5 0v6l-5.4 9a2 2 0 0 0 1.7 3h11.4a2 2 0 0 0 1.7-3L14 9V3M8 15h8"/></svg>',
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 3a9 9 0 1 0 0 18h1.2a2 2 0 0 0 1.5-3.3 1.8 1.8 0 0 1 1.4-3h1.4A3.5 3.5 0 0 0 21 11.2C21 6.7 17 3 12 3Z"/><circle cx="7.5" cy="10" r="1"/><circle cx="11" cy="7" r="1"/><circle cx="16" cy="8" r="1"/></svg>',
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M8 3h8m-6 0v6l-5.4 9a2 2 0 0 0 1.7 3h11.4a2 2 0 0 0 1.7-3L12 9V3M7.5 16h9"/><path d="m4 20 16-16"/></svg>',
            '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M20 4c-8 0-14 4-14 11a5 5 0 0 0 5 5c7 0 9-8 9-16Z"/><path d="M4 21c3-5 6-8 11-11"/></svg>',
        ];
    @endphp

    <section class="pdp-formula-reveal" aria-labelledby="pdp-formula-title">
                <div class="pdp-formula-shell">
                    <header class="pdp-formula-heading section-heading center">
                        <p class="pdp-formula-eyebrow eyebrow">{{ $formulaEyebrow }}</p>
                        <h2 id="pdp-formula-title">{!! \App\Support\HtmlSanitizer::clean($formulaHeading) !!}</h2>
                    </header>
                    <h3 class="pdp-formula-product-name">{{ $formulaSubheading }}</h3>
                    @if(!empty($formulaTag))
                    <div class="pdp-ayurveda-pill">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M9 3h6m-5 0v6l-5.5 9.2A1.9 1.9 0 0 0 6.1 21h11.8a1.9 1.9 0 0 0 1.6-2.8L14 9V3M8 15h8"/></svg>
                        {{ $formulaTag }}
                    </div>
                    @endif
                    <div class="pdp-formula-stage">
                        @if(!empty($formulaBgWord))
                            <span class="pdp-formula-word brain-hero-word" aria-hidden="true">{{ $formulaBgWord }}</span>
                        @endif
                        <img src="{{ $formulaHeroImg }}" alt="{{ $formulaSubheading }}">
                        <div class="pdp-formula-stat pdp-formula-stat--left">
                            <strong>{{ $statLeftNum }}</strong>
                            <b>{{ $statLeftTitle }}@if(!empty($statLeftSub))<br><small>{{ $statLeftSub }}</small>@endif</b>
                        </div>
                        <div class="pdp-formula-stat pdp-formula-stat--right">
                            <strong>{{ $statRightNum }}</strong>
                            <b>{{ $statRightTitle }}@if(!empty($statRightSub))<br><small>{{ $statRightSub }}</small>@endif</b>
                        </div>
                    </div>
                    @if(count($productFormulaBadges) > 0)
                    <div class="pdp-formula-badges" aria-label="Product qualities">
                        @foreach($productFormulaBadges as $idx => $badgeText)
                            @if(!empty($badgeText))
                                @php
                                    $toneClass = 'tone-' . ($idx % 4);
                                    $badgeSvg = $formulaBadgeSvgs[$idx % 4];
                                @endphp
                                <div><span class="pdp-formula-icon {{ $toneClass }}" aria-hidden="true">{!! $badgeSvg !!}</span><b>{{ $badgeText }}</b></div>
                            @endif
                        @endforeach
                    </div>
                    @endif
                    @if(!empty($formulaCaption))
                        <p class="pdp-formula-caption">{{ $formulaCaption }}</p>
                    @endif
                    <div class="pdp-formula-actions">
                        @if(!empty($formulaBtnPrimaryText))
                            <a class="pdp-formula-primary" href="{{ $formulaBtnPrimaryUrl }}">{{ $formulaBtnPrimaryText }} <span aria-hidden="true">→</span></a>
                        @endif
                        @if(!empty($formulaBtnSecondaryText))
                            <a class="pdp-formula-secondary" href="{{ $formulaBtnSecondaryUrl }}">{{ $formulaBtnSecondaryText }} <span aria-hidden="true">→</span></a>
                        @endif
                    </div>
                    @if(!empty($formulaFootnote))
                        <p class="pdp-formula-note">{{ $formulaFootnote }}</p>
                    @endif
                </div>
    </section>

    <div class="ps-inner">
            @php
                $benefitCards = is_array($product->benefits_cards) ? $product->benefits_cards : [];
                if (empty($benefitCards) && $isBrainBoosterProduct) {
                    $benefitCards = [
                        ['title' => 'Nutrition for Curious Minds', 'description' => 'B vitamins contribute to normal nervous-system function, supporting everyday nutrition through their learning years.', 'icon' => 'img/brain.png'],
                        ['title' => 'Ayurveda Meets Modern Nutrition', 'description' => 'Brahmi and Shankhpushpi come together with algal DHA, choline, vitamins and minerals.', 'icon' => 'img/brahmi.png'],
                        ['title' => 'Growing, Playing, Exploring', 'description' => 'Vitamin D3 supports normal bone development, while B vitamins help the body release energy from food.', 'icon' => 'img/bones.png'],
                        ['title' => 'A Little Routine They Can Enjoy', 'description' => 'Red grape flavour, plant-based pectin and no refined sugar, gelatin, preservatives or added colours.', 'icon' => 'img/btn-leafimg.png'],
                    ];
                }
            @endphp

            @if (count($benefitCards) > 0)
            <!-- DIVIDER -->
            <div class="ps-divider reveal">
                <div class="div-badge"> The Nutribuddy Benefits</div>
            </div>

            <div class="problem-grid benefits-grid">
                @php
                    $nbClasses = [
                        ['pc' => 'pc1', 'd' => 'd1', 'pi' => 'pi1'],
                        ['pc' => 'pc2', 'd' => 'd2', 'pi' => 'pi2'],
                        ['pc' => 'pc3', 'd' => 'd3', 'pi' => 'pi3'],
                        ['pc' => 'pc1', 'd' => 'd1', 'pi' => 'pi4'],
                    ];
                @endphp
                @foreach($benefitCards as $index => $card)
                    @php
                        $c = $nbClasses[$index % 4];
                        $iconUrl = !empty($card['icon']) ? $problemSolutionAsset($card['icon']) : '';
                    @endphp
                    <div class="prob-card {{ $c['pc'] }} reveal {{ $c['d'] }}">
                        @if($iconUrl)
                        <div class="prob-icon {{ $c['pi'] }}"><img src="{{ $iconUrl }}" alt="{{ $card['title'] ?? '' }}" loading="lazy" decoding="async"></div>
                        @endif
                        <div class="prob-name">{{ $card['title'] ?? '' }}</div>
                        <p class="prob-text">{{ $card['description'] ?? '' }}</p>
                    </div>
                @endforeach
            </div>
            @endif
            <!-- SOLUTION -->


            <!-- <div class="block-label reveal">
                                                    <div class="blabel bl-sol">✅ NutriBuddy Solution</div>
                                                    <div class="bline g"></div>
                                                </div> -->

        </div>
    </section>

    <!-- ════════════════════════════════════════════════   ══════════════════════════════════════════
                                                     PARENT REVIEWS
                                                ══════════════════════════════════════════ -->
    <section class="pdp-family" data-pdp-family aria-labelledby="pdp-family-title">
        <div class="pdp-family-shell">
            <header class="pdp-family-heading">
                <p class="pdp-family-eyebrow">EXPLORE THE NUTRIBUDDY FAMILY</p>
                <h2 id="pdp-family-title">One favourite. <em>Or a little more.</em></h2>
                <p>Individual products and thoughtful combos, all in one place.</p>
            </header>

            <div class="pdp-family-toolbar">
                <div class="pdp-family-tabs" role="tablist" aria-label="Shop products and combos">
                    <button type="button" role="tab" id="pdp-family-tab-products" aria-selected="true" aria-controls="pdp-family-panel-products" data-family-tab="products" tabindex="0">
                        Individual products <span>{{ $familyProducts->count() }}</span>
                    </button>
                    <button type="button" role="tab" id="pdp-family-tab-combos" aria-selected="false" aria-controls="pdp-family-panel-combos" data-family-tab="combos" tabindex="-1">
                        Combo packs <span>{{ $familyComboProducts->count() }}</span>
                    </button>
                </div>
            </div>

            <div class="pdp-family-panel" id="pdp-family-panel-products" role="tabpanel" aria-labelledby="pdp-family-tab-products" data-family-panel="products">
                <div class="pdp-family-track" data-family-track>
                    @foreach ($familyProducts as $familyProduct)
                        @php
                            $famActiveVariants = $familyProduct->variants
                                ->filter(fn($v) => $v->is_active)
                                ->sortBy([['is_default', 'desc'], ['position', 'asc'], ['id', 'asc']])
                                ->values();
                            $famVariantsWithAttrs = $famActiveVariants
                                ->filter(fn($v) => is_array($v->attributes) && count(array_filter($v->attributes, fn($val) => trim((string) $val) !== '')) > 0)
                                ->values();
                            $famPool = $famVariantsWithAttrs->isNotEmpty() ? $famVariantsWithAttrs : $famActiveVariants;
                            $famDefaultVariant = $famPool->firstWhere('is_default', true)
                                ?: $famPool->first()
                                ?: $famActiveVariants->first();

                            $familyPrice = (float) ($famDefaultVariant?->display_price ?? $familyProduct->display_price);
                            $familyComparePrice = (float) ($famDefaultVariant?->display_compare_price ?? ($familyProduct->display_compare_price ?? 0));
                            $famDefAttrs = is_array($famDefaultVariant?->attributes) ? $famDefaultVariant->attributes : [];

                            $famFlavourAttrName = null;
                            $famFlavors = collect();
                            $famSizeAttrName = null;
                            $famSizes = collect();
                            $famAgeAttrName = null;
                            $famAges = collect();

                            foreach ($famVariantsWithAttrs as $v) {
                                foreach ($v->attributes ?? [] as $k => $val) {
                                    $cleanVal = trim((string) $val);
                                    if ($cleanVal === '') {
                                        continue;
                                    }
                                    $keyLower = strtolower(trim((string) $k));
                                    if ($keyLower === 'flavour' || $keyLower === 'flavor') {
                                        $famFlavourAttrName ??= (string) $k;
                                        $famFlavors->push($cleanVal);
                                    } elseif ($isSizeAttribute($k)) {
                                        $famSizeAttrName ??= (string) $k;
                                        $famSizes->push($cleanVal);
                                    } elseif ($isAgeAttribute($k)) {
                                        $famAgeAttrName ??= (string) $k;
                                        $famAges->push($cleanVal);
                                    }
                                }
                            }

                            $famFlavors = $famFlavors->filter()->unique()->values();
                            if ($famFlavors->isEmpty() && trim((string) ($familyProduct->flavor ?? '')) !== '') {
                                $famFlavors = collect([trim((string) $familyProduct->flavor)]);
                            }

                            $famSizes = $famSizes->filter()->unique()->values();
                            if ($famSizes->isEmpty() && trim((string) ($familyProduct->pack_size ?? '')) !== '') {
                                $famSizes = collect([trim((string) $familyProduct->pack_size)]);
                            }

                            $famAges = $famAges->filter()->unique()->values();
                            if ($famAges->isEmpty() && trim((string) ($familyProduct->age_group ?? '')) !== '') {
                                $famAges = collect([trim((string) $familyProduct->age_group)]);
                            }

                            $famDefFlavor = trim((string) (collect($famDefAttrs)->first(fn($val, $k) => in_array(strtolower(trim((string) $k)), ['flavour', 'flavor'], true)) ?? $famFlavors->first() ?? ''));
                            $famDefSize = trim((string) (collect($famDefAttrs)->first(fn($val, $k) => $isSizeAttribute($k)) ?? $famSizes->first() ?? ''));
                            $famDefAge = trim((string) (collect($famDefAttrs)->first(fn($val, $k) => $isAgeAttribute($k)) ?? $famAges->first() ?? ''));

                            $famDefaultLabel = collect($famDefAttrs)
                                ->filter(fn($val) => trim((string) $val) !== '')
                                ->map(fn($val, $k) => $k . ': ' . trim((string) $val))
                                ->implode(' / ');
                            if ($famDefaultLabel === '' && $famDefaultVariant) {
                                $famDefaultLabel = trim((string) ($famDefaultVariant->name ?? ''));
                            }

                            $famVariantsPayload = $famPool->map(function ($v) {
                                $inv = $v->inventory;
                                $sq = (int) ($inv?->stock_qty ?? 0);
                                $ts = (bool) ($inv?->track_stock ?? false);
                                $cleanAttrs = [];
                                foreach ($v->attributes ?? [] as $k => $val) {
                                    $cleanVal = trim((string) $val);
                                    if ($cleanVal !== '') {
                                        $cleanAttrs[(string) $k] = $cleanVal;
                                    }
                                }
                                return [
                                    'id' => $v->id,
                                    'name' => $v->name,
                                    'attributes' => $cleanAttrs,
                                    'price' => (float) $v->display_price,
                                    'compare_price' => (float) ($v->display_compare_price ?? 0),
                                    'available' => !$ts || (($inv?->is_in_stock ?? true) && ($sq - (int) ($inv?->reserved_qty ?? 0)) > 0),
                                ];
                            })->values()->all();

                            $famDefaultInv = $famDefaultVariant?->inventory;
                            $famIsAvailable = !$famDefaultInv || !$famDefaultInv->track_stock
                                || (($famDefaultInv->is_in_stock ?? true) && ((int) $famDefaultInv->stock_qty - (int) $famDefaultInv->reserved_qty) > 0);
                            $famImageUrl = $familyProductImage($familyProduct);
                        @endphp
                        <article class="pdp-family-card"
                            data-family-card
                            data-product-id="{{ $familyProduct->id }}"
                            data-product-name="{{ $familyProduct->name }}"
                            data-product-url="{{ route('product.show', $familyProduct->slug) }}"
                            data-product-image="{{ $famImageUrl }}"
                            data-selected-variant-id="{{ $famDefaultVariant?->id }}"
                            data-selected-variant-label="{{ $famDefaultLabel }}"
                            data-selected-variant-price="{{ $familyPrice }}"
                            data-variants='{{ json_encode($famVariantsPayload, JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) }}'>
                            <a class="pdp-family-image" href="{{ route('product.show', $familyProduct->slug) }}" aria-label="Explore {{ $familyProduct->name }}">
                                <img src="{{ $famImageUrl }}" alt="{{ $familyProduct->name }}" loading="lazy" decoding="async">
                            </a>
                            <div class="pdp-family-card-copy">
                                <h3>{{ $familyProduct->name }}</h3>

                                @if ($famFlavors->isNotEmpty() || $famSizes->isNotEmpty() || $famAges->isNotEmpty())
                                    <div class="pdp-family-variants" aria-label="Options for {{ $familyProduct->name }}">
                                        @if ($famFlavors->isNotEmpty())
                                            <div class="pdp-family-variant-col">
                                                <label class="pdp-family-variant-label" for="famFlavour_{{ $familyProduct->id }}">FLAVOUR</label>
                                                <div class="pdp-family-select-wrap">
                                                    <select id="famFlavour_{{ $familyProduct->id }}" class="pdp-family-select" aria-label="Flavour"
                                                        data-family-select
                                                        data-attribute="{{ $famFlavourAttrName ?: '__static_flavour' }}">
                                                        @foreach ($famFlavors as $flavorOption)
                                                            <option value="{{ $flavorOption }}" {{ strcasecmp($famDefFlavor, $flavorOption) === 0 ? 'selected' : '' }}>{{ $flavorOption }}</option>
                                                        @endforeach
                                                    </select>
                                                    <span class="pdp-family-chevron" aria-hidden="true"></span>
                                                </div>
                                            </div>
                                        @endif
                                        @if ($famSizes->isNotEmpty())
                                            <div class="pdp-family-variant-col">
                                                <label class="pdp-family-variant-label" for="famSize_{{ $familyProduct->id }}">SIZE</label>
                                                <div class="pdp-family-select-wrap">
                                                    <select id="famSize_{{ $familyProduct->id }}" class="pdp-family-select" aria-label="Size"
                                                        data-family-select
                                                        data-attribute="{{ $famSizeAttrName ?: '__static_size' }}">
                                                        @foreach ($famSizes as $sizeOption)
                                                            <option value="{{ $sizeOption }}" {{ strcasecmp($famDefSize, $sizeOption) === 0 ? 'selected' : '' }}>{{ $sizeOption }}</option>
                                                        @endforeach
                                                    </select>
                                                    <span class="pdp-family-chevron" aria-hidden="true"></span>
                                                </div>
                                            </div>
                                        @endif
                                        @if ($famAges->isNotEmpty())
                                            <div class="pdp-family-variant-col">
                                                <label class="pdp-family-variant-label" for="famAge_{{ $familyProduct->id }}">SUITABLE AGE</label>
                                                <div class="pdp-family-select-wrap">
                                                    <select id="famAge_{{ $familyProduct->id }}" class="pdp-family-select" aria-label="Suitable Age"
                                                        data-family-select
                                                        data-attribute="{{ $famAgeAttrName ?: '__static_age' }}">
                                                        @foreach ($famAges as $ageOption)
                                                            <option value="{{ $ageOption }}" {{ strcasecmp($famDefAge, $ageOption) === 0 ? 'selected' : '' }}>{{ $ageOption }}</option>
                                                        @endforeach
                                                    </select>
                                                    <span class="pdp-family-chevron" aria-hidden="true"></span>
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                @endif
                                <div class="pdp-family-price" data-family-price>
                                    <strong>₹{{ number_format($familyPrice, 0) }}</strong>
                                    @if ($familyComparePrice > $familyPrice)
                                        <s>₹{{ number_format($familyComparePrice, 0) }}</s>
                                    @endif
                                </div>
                                <a class="pdp-family-link" href="{{ route('product.show', $familyProduct->slug) }}">View product <span aria-hidden="true">→</span></a>
                                <button type="button" class="pdp-family-cart" data-family-add-btn {{ $famIsAvailable ? '' : 'disabled' }}>
                                    {{ $famIsAvailable ? 'Add to cart +' : 'Out of Stock' }}
                                </button>
                            </div>
                        </article>
                    @endforeach
                </div>
                <div class="pdp-family-carousel-footer">
                    <div class="pdp-family-arrows">
                        <button type="button" data-family-move="-1" aria-label="Previous product">‹</button>
                        <button type="button" data-family-move="1" aria-label="Next product">›</button>
                    </div>
                </div>
            </div>

            <div class="pdp-family-panel" id="pdp-family-panel-combos" role="tabpanel" aria-labelledby="pdp-family-tab-combos" data-family-panel="combos" hidden>
                <div class="pdp-family-track" data-family-track>
                    @forelse ($familyComboProducts as $comboPack)
                        @php
                            $comboActiveVariants = $comboPack->variants
                                ->filter(fn($v) => $v->is_active)
                                ->sortBy([['is_default', 'desc'], ['position', 'asc'], ['id', 'asc']])
                                ->values();
                            $comboVariant = $comboActiveVariants->first();
                            $comboPrice = (float) ($comboVariant?->display_price ?? $comboPack->display_price);
                            $comboComparePrice = (float) ($comboVariant?->display_compare_price ?? ($comboPack->display_compare_price ?? 0));
                            $comboSaving = max(0, $comboComparePrice - $comboPrice);

                            $comboImages = collect();
                            foreach ($comboPack->comboItems as $comboItem) {
                                $childProd = $comboItem->childVariant?->product;
                                if (!$childProd) {
                                    continue;
                                }
                                $childImgUrl = $familyProductImage($childProd);
                                $repeatCount = max(1, (int) $comboItem->quantity);
                                for ($qIdx = 0; $qIdx < $repeatCount && $comboImages->count() < 3; $qIdx++) {
                                    $comboImages->push([
                                        'src' => $childImgUrl,
                                        'alt' => $childProd->name,
                                    ]);
                                }
                            }
                            if ($comboImages->isEmpty()) {
                                $comboImages->push([
                                    'src' => $familyProductImage($comboPack),
                                    'alt' => $comboPack->name,
                                ]);
                            }

                            $comboItemsSummary = $comboPack->comboItems
                                ->map(function ($comboItem) {
                                    $childName = $comboItem->childVariant?->product?->name ?? $comboItem->childVariant?->name;
                                    if (!$childName) {
                                        return null;
                                    }
                                    $qtyPrefix = (int) $comboItem->quantity > 1 ? ((int) $comboItem->quantity . ' × ') : '';
                                    return $qtyPrefix . $childName;
                                })
                                ->filter()
                                ->implode(' + ');
                            $comboDescription = $comboPack->combo_tagline
                                ?: ($comboPack->short_description ? \Illuminate\Support\Str::limit(strip_tags((string) $comboPack->short_description), 105) : $comboItemsSummary);

                            $comboTotalQty = max($comboPack->comboItems->sum('quantity'), $comboPack->comboItems->count());
                            $comboFactLabel = trim((string) ($comboPack->age_group ?: ($comboPack->combo_badge ?: ($comboPack->category?->name ?? 'Combo pack'))));

                            $comboPlans = $comboPack->subscriptionPlans->isNotEmpty()
                                ? $comboPack->subscriptionPlans
                                : $storewideSubscriptionPlans;
                            $comboMinRenewal = $comboPlans->isNotEmpty()
                                ? (float) $comboPlans->min('recurring_price')
                                : null;

                            $comboInv = $comboVariant?->inventory;
                            $comboSelfAvailable = !$comboInv || !$comboInv->track_stock
                                || (($comboInv->is_in_stock ?? true) && ((int) $comboInv->stock_qty - (int) $comboInv->reserved_qty) > 0);
                            $comboIsAvailable = $comboSelfAvailable && $isComboChildrenAvailable($comboPack);
                            $comboPrimaryImg = $comboImages->first()['src'] ?? $familyProductImage($comboPack);
                        @endphp
                        <article class="pdp-family-card pdp-family-combo-card"
                            data-family-card
                            data-product-id="{{ $comboPack->id }}"
                            data-product-name="{{ $comboPack->name }}"
                            data-product-url="{{ route('product.show', $comboPack->slug) }}"
                            data-product-image="{{ $comboPrimaryImg }}"
                            data-selected-variant-id="{{ $comboVariant?->id }}"
                            data-selected-variant-label="{{ trim((string) ($comboVariant?->name ?? '')) }}"
                            data-selected-variant-price="{{ $comboPrice }}"
                            data-variants='[]'>
                            <a class="pdp-family-combo-image" href="{{ route('product.show', $comboPack->slug) }}" aria-label="{{ $comboPack->name }} product combination">
                                @foreach ($comboImages as $comboImage)
                                    <img src="{{ $comboImage['src'] }}" alt="{{ $comboImage['alt'] }}" loading="lazy" decoding="async">
                                @endforeach
                            </a>
                            <div class="pdp-family-card-copy">
                                <h3>{{ $comboPack->name }}</h3>
                                <p>{{ $comboDescription ?: $comboPack->name }}</p>
                                <div class="pdp-family-facts">
                                    <span>{{ $comboFactLabel }}</span>
                                    @if ($comboTotalQty > 0)
                                        <span>{{ $comboTotalQty }} {{ $comboTotalQty === 1 ? 'product' : 'products' }}</span>
                                    @endif
                                </div>
                                <div class="pdp-family-price" data-family-price>
                                    <strong>₹{{ number_format($comboPrice, 0) }}</strong>
                                    @if ($comboComparePrice > $comboPrice)
                                        <s>₹{{ number_format($comboComparePrice, 0) }}</s>
                                    @endif
                                    @if ($comboSaving > 0)
                                        <span class="pdp-family-saving">Save ₹{{ number_format($comboSaving, 0) }}</span>
                                    @endif
                                </div>
                                @if ($comboMinRenewal !== null && $comboMinRenewal > 0)
                                    <p class="pdp-family-renewal">Subscribe from ₹{{ number_format($comboMinRenewal, 0) }}/month</p>
                                @endif
                                <a class="pdp-family-link" href="{{ route('product.show', $comboPack->slug) }}">Explore combo <span aria-hidden="true">→</span></a>
                                <button type="button" class="pdp-family-cart" data-family-add-btn {{ $comboIsAvailable ? '' : 'disabled' }}>
                                    {{ $comboIsAvailable ? 'Add to cart +' : 'Out of Stock' }}
                                </button>
                            </div>
                        </article>
                    @empty
                        <article class="pdp-family-card pdp-family-combo-card">
                            <div class="pdp-family-card-copy">
                                <h3>No combo packs available yet</h3>
                                <p>Check back soon for new NutriBuddy bundle packs.</p>
                                <a class="pdp-family-link" href="{{ route('product', ['type' => 'combos']) }}">Explore products <span aria-hidden="true">→</span></a>
                            </div>
                        </article>
                    @endforelse
                </div>
                <div class="pdp-family-carousel-footer">
                    <div class="pdp-family-arrows">
                        <button type="button" data-family-move="-1" aria-label="Previous combo pack">‹</button>
                        <button type="button" data-family-move="1" aria-label="Next combo pack">›</button>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <section class="pdp-subscribe-story" aria-labelledby="pdp-subscribe-story-title">
        <p class="pdp-subscribe-story-eyebrow">SUBSCRIBE &amp; SAVE</p>
        <h2 id="pdp-subscribe-story-title">Never run out. <em>Save from month two.</em></h2>

        <div class="pdp-subscribe-story-steps">
            <article>
                <span>1</span>
                <h3>Pick your plan</h3>
                <p>Choose 2, 3 or 4 monthly deliveries of Brain Booster.</p>
            </article>
            <article>
                <span>2</span>
                <h3>See every payment</h3>
                <p>Pay ₹649 today. Your selected lower price starts in month two.</p>
            </article>
            <article>
                <span>3</span>
                <h3>Stay in control</h3>
                <p>Pause or cancel future deliveries. No full-plan payment upfront.</p>
            </article>
        </div>

        <a class="pdp-subscribe-story-cta" href="#pdp-purchase-options" data-pdp-subscribe-cta>
            Choose my plan <span aria-hidden="true">→</span>
        </a>
    </section>

       @include('partials.parent-reviews')

    @include('frontend.storefront.products.partials.leave-review')

    <!-- ══════════════════════════════════════════
                                                     FAQ
                                                ══════════════════════════════════════════ -->
    @include('partials.faq-section', [
        'faqs' => $product->faqs,
        'faqTitle' => $product->faq_title,
    ])

    <div class="newsletter reveal">
        <span class="sec-eye">Stay in the Loop</span>
        <h2 class="sec-title">Wellness Tips for Your Little Ones</h2>
        <p class="nl-sub">Join 25,000+ parents getting Ayurvedic parenting tips, exclusive discounts & early product access
            every week.</p>
        <form class="nl-form newsletterSubscribeForm" action="{{ route('newsletter.subscribe') }}" method="POST">
            @csrf
            <input type="hidden" name="source" value="newsletter_block">
            <input class="nl-input" type="email" name="email" maxlength="50" placeholder="Enter your email address"
                required>
            <button class="hbtn hbtn-main" type="submit" style="padding:13px 28px;font-size:.9rem">Subscribe</button>
            <div class="newsletterSubscribeMessage"
                style="display:none;width:100%;margin-top:8px;font-size:.82rem;font-weight:800;text-align:center;"></div>
        </form>
    </div>

    <div class="pdp-sticky-purchase" data-pdp-sticky-purchase aria-hidden="true">
        <div class="pdp-sticky-product">
            <img src="{{ $mainGalleryImageUrl }}" alt="">
            <span>
                <b>{{ $isBrainBoosterProduct ? 'Brain Booster Gummies' : $product->name }}</b>
                <small>{{ $isBrainBoosterProduct ? 'Red grape · 30 gummies · Ages 4+' : collect([$defFlavour, $defPack, $defAge])->filter()->implode(' · ') }}</small>
            </span>
        </div>
        <div class="pdp-sticky-price">
            <b id="pdpStickyPrice">₹{{ number_format($initialPrice, 0) }}</b>
            <small data-pdp-sticky-purchase-type>One-time purchase</small>
        </div>
        <button type="button" class="pdp-sticky-action pdp-sticky-cart" data-pdp-sticky-action="cart">
            Add to Cart
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.7 13.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>
        </button>
        <button type="button" class="pdp-sticky-action pdp-sticky-buy" data-pdp-sticky-action="buy">
            Buy Now
            <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
        </button>
    </div>
@endsection
@push('scripts')

    @php

        $nbPdpConfig = [

            'enabled' => true,

            'productId' => (string) $product->id,

            'selectedVariantId' => (string) ($defVariant?->id ?? ''),

            'variants' => $frontendVariants,

            'subscriptionPlans' => $subscriptionPlansList,

            'subscribeCheckoutUrl' => route('subscribe.checkout'),

            'selectedAttributes' => $initialSelectedAttributes,

            'isLoggedIn' => auth()->check(),

            'checkoutUrl' => route('checkout.index'),

            'fallbackCartMeta' => [

                'product_name' => $product->name,

                'variant_name' => '',

                'image' => $mainGalleryImageUrl,

                'unit_price' => (float) $initialPrice,

                'product_url' => request()->path(),

            ],

        ];

    @endphp

    <script id="nbPdpConfig" type="application/json">@json($nbPdpConfig)</script>

    <script>

        document.addEventListener('DOMContentLoaded', function () {

            const purchaseOptions = Array.from(document.querySelectorAll('[data-pdp-purchase-option]'));
            const purchaseInputs = Array.from(document.querySelectorAll('input[name="pdpPurchaseOption"]'));
            const subscriptionOption = document.querySelector('.pdp-subscription-option');
            const subscriptionPanel = document.getElementById('pdpSubscriptionPanel');
            const subscriptionToggle = document.getElementById('pdpSubscriptionToggle');
            const actionRow = document.querySelector('.pdp-action-row');
            const subscriptionCta = document.getElementById('pdpSubscriptionCta');

            if (subscriptionOption && subscriptionPanel && subscriptionToggle) {
                function setSubscriptionPanel(open) {
                    subscriptionPanel.hidden = !open;
                    subscriptionOption.classList.toggle('is-open', open);
                    subscriptionToggle.setAttribute('aria-expanded', open ? 'true' : 'false');
                    if (actionRow) actionRow.hidden = open;
                    if (subscriptionCta) subscriptionCta.hidden = !open;
                }

                purchaseInputs.forEach(function (input) {
                    input.addEventListener('change', function () {
                        purchaseOptions.forEach(function (option) {
                            const optionInput = option.querySelector('input[name="pdpPurchaseOption"]');
                            option.classList.toggle('selected', optionInput === input && input.checked);
                        });

                        setSubscriptionPanel(input.value === 'subscribe' && input.checked);
                    });
                });

                subscriptionToggle.addEventListener('click', function (event) {
                    event.preventDefault();
                    event.stopPropagation();

                    const subscriptionInput = subscriptionOption.querySelector('input[name="pdpPurchaseOption"]');

                    if (!subscriptionInput.checked) {
                        subscriptionInput.checked = true;
                        subscriptionInput.dispatchEvent(new Event('change', { bubbles: true }));
                        return;
                    }

                    setSubscriptionPanel(subscriptionPanel.hidden);
                });

                const selectedPurchaseInput = purchaseInputs.find(function (input) {
                    return input.checked;
                });

                setSubscriptionPanel(selectedPurchaseInput?.value === 'subscribe');
            }

            const pdpAccordions = Array.from(document.querySelectorAll('.pdp-accordions details.pdp-accordion'));
            pdpAccordions.forEach(function (detail) {
                detail.addEventListener('toggle', function () {
                    if (detail.open) {
                        pdpAccordions.forEach(function (other) {
                            if (other !== detail && other.open) {
                                other.open = false;
                            }
                        });
                    }
                });
            });

            document.querySelectorAll('.ps-problems-section .problem-grid').forEach(function (grid, gridIndex) {

                const cards = Array.from(grid.querySelectorAll('.prob-card'));



                if (cards.length < 2 || grid.dataset.sliderReady === 'true') {

                    return;

                }



                grid.dataset.sliderReady = 'true';

                grid.classList.add('problem-slider-track');

                grid.setAttribute('aria-label', gridIndex === 0 ? 'Kids real problems slider' : 'Nutribuddy benefits slider');



                const controls = document.createElement('div');

                controls.className = 'problem-slider-controls';



                const prevBtn = document.createElement('button');

                prevBtn.type = 'button';

                prevBtn.className = 'problem-slider-btn problem-slider-prev';

                prevBtn.setAttribute('aria-label', 'Previous slide');

                prevBtn.textContent = '\u2039';



                const dots = document.createElement('div');

                dots.className = 'problem-slider-dots';

                dots.setAttribute('aria-hidden', 'true');



                const dotBtns = cards.map(function (_, index) {

                    const dot = document.createElement('button');

                    dot.type = 'button';

                    dot.className = 'problem-slider-dot';

                    dot.tabIndex = -1;

                    dot.addEventListener('click', function () {

                        scrollToCard(index);

                    });

                    dots.appendChild(dot);

                    return dot;

                });



                const nextBtn = document.createElement('button');

                nextBtn.type = 'button';

                nextBtn.className = 'problem-slider-btn problem-slider-next';

                nextBtn.setAttribute('aria-label', 'Next slide');

                nextBtn.textContent = '\u203A';



                controls.append(prevBtn, dots, nextBtn);

                grid.insertAdjacentElement('afterend', controls);



                function getActiveIndex() {

                    const gridLeft = grid.getBoundingClientRect().left;

                    return cards.reduce(function (closestIndex, card, index) {

                        const currentDistance = Math.abs(card.getBoundingClientRect().left - gridLeft);

                        const closestDistance = Math.abs(cards[closestIndex].getBoundingClientRect().left - gridLeft);

                        return currentDistance < closestDistance ? index : closestIndex;

                    }, 0);

                }



                function scrollToCard(index) {

                    const card = cards[Math.max(0, Math.min(index, cards.length - 1))];

                    grid.scrollTo({

                        left: card.offsetLeft - cards[0].offsetLeft,

                        behavior: 'smooth'

                    });

                }



                function updateControls() {

                    const activeIndex = getActiveIndex();

                    prevBtn.disabled = activeIndex === 0;

                    nextBtn.disabled = activeIndex === cards.length - 1;

                    dotBtns.forEach(function (dot, index) {

                        dot.classList.toggle('is-active', index === activeIndex);

                    });

                }



                prevBtn.addEventListener('click', function () {

                    scrollToCard(getActiveIndex() - 1);

                });



                nextBtn.addEventListener('click', function () {

                    scrollToCard(getActiveIndex() + 1);

                });



                grid.addEventListener('scroll', function () {

                    window.requestAnimationFrame(updateControls);

                }, { passive: true });



                window.addEventListener('resize', updateControls);

                updateControls();

            });



            document.querySelectorAll('.transform-list').forEach(function (track) {

                const cards = Array.from(track.querySelectorAll('.tr-item'));



                if (cards.length < 2 || track.dataset.sliderReady === 'true') {

                    return;

                }



                track.dataset.sliderReady = 'true';

                track.setAttribute('aria-label', 'Transformation results slider');



                const controls = document.createElement('div');

                controls.className = 'transform-slider-controls';



                const prevBtn = document.createElement('button');

                prevBtn.type = 'button';

                prevBtn.className = 'transform-slider-btn transform-slider-prev';

                prevBtn.setAttribute('aria-label', 'Previous result');

                prevBtn.textContent = '\u2039';



                const dots = document.createElement('div');

                dots.className = 'transform-slider-dots';

                dots.setAttribute('aria-hidden', 'true');



                const dotBtns = cards.map(function (_, index) {

                    const dot = document.createElement('button');

                    dot.type = 'button';

                    dot.className = 'transform-slider-dot';

                    dot.tabIndex = -1;

                    dot.addEventListener('click', function () {

                        scrollToCard(index);

                    });

                    dots.appendChild(dot);

                    return dot;

                });



                const nextBtn = document.createElement('button');

                nextBtn.type = 'button';

                nextBtn.className = 'transform-slider-btn transform-slider-next';

                nextBtn.setAttribute('aria-label', 'Next result');

                nextBtn.textContent = '\u203A';



                controls.append(prevBtn, dots, nextBtn);

                track.insertAdjacentElement('afterend', controls);



                function getActiveIndex() {

                    const trackLeft = track.getBoundingClientRect().left;

                    return cards.reduce(function (closestIndex, card, index) {

                        const currentDistance = Math.abs(card.getBoundingClientRect().left - trackLeft);

                        const closestDistance = Math.abs(cards[closestIndex].getBoundingClientRect().left - trackLeft);

                        return currentDistance < closestDistance ? index : closestIndex;

                    }, 0);

                }



                function scrollToCard(index) {

                    const card = cards[Math.max(0, Math.min(index, cards.length - 1))];

                    track.scrollTo({

                        left: card.offsetLeft - cards[0].offsetLeft,

                        behavior: 'smooth'

                    });

                }



                function updateControls() {

                    const activeIndex = getActiveIndex();

                    prevBtn.disabled = activeIndex === 0;

                    nextBtn.disabled = activeIndex === cards.length - 1;

                    dotBtns.forEach(function (dot, index) {

                        dot.classList.toggle('is-active', index === activeIndex);

                    });

                }



                prevBtn.addEventListener('click', function () {

                    scrollToCard(getActiveIndex() - 1);

                });



                nextBtn.addEventListener('click', function () {

                    scrollToCard(getActiveIndex() + 1);

                });



                track.addEventListener('scroll', function () {

                    window.requestAnimationFrame(updateControls);

                }, { passive: true });



                window.addEventListener('resize', updateControls);

                updateControls();

            });





        });

    </script>

@endpush
