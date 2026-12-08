<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $appends = ['display_price', 'display_compare_price'];

    protected $fillable = [
        'category_id',
        'tax_rate_id',
        'name',
        'slug',
        'sku',
        'product_type',
        'is_variant_enabled',
        'brand',
        'hsn_code',
        'short_description',
        'description',
        'accordion_tabs',
        'base_price',
        'compare_at_price',
        'cost_price',
        'bottom_price',
        'low_stock_threshold',
        'expiry_alert_days',
        'reorder_cycle_days',
        'shipping_price',
        'currency',
        'is_active',
        'is_combo',
        'combo_tagline',
        'combo_badge',
        'is_featured',
        'published_at',
        'meta_title',
        'meta_description',
        'meta_keywords',
        'variant_types',
        'tags',
        'flavor',
        'pack_size',
        'age_group',
        'dosage',
        'routine',
        'card_image_path',
        'card_hover_image_path',
        'ps_brand_title',
        'ps_product_title',
        'ps_tagline_items',
        'ps_left_label',
        'ps_left_cards',
        'ps_center_image',
        'ps_right_label',
        'ps_right_cards',
        'ps_shelf_left_image',
        'ps_shelf_right_image',
        'transform_description',
        'transform_main_image',
        'transform_before_image',
        'transform_before_label',
        'transform_before_sublabel',
        'transform_after_image',
        'transform_after_label',
        'transform_after_sublabel',
        'transform_results',
        'benefits_cards',
        'problem_heading',
        'problem_title',
        'problem_subtitle',
        'problem_cards',
        'features_heading',
        'features_title',
        'features_subtitle',
        'features_items',
        'features_comparison_title',
        'features_comparison_rows',
        'formula_eyebrow',
        'formula_heading',
        'formula_subheading',
        'formula_tag',
        'formula_bg_word',
        'formula_image',
        'formula_stat_left_num',
        'formula_stat_left_title',
        'formula_stat_left_sub',
        'formula_stat_right_num',
        'formula_stat_right_title',
        'formula_stat_right_sub',
        'formula_badges',
        'formula_caption',
        'formula_button_primary_text',
        'formula_button_primary_url',
        'formula_button_secondary_text',
        'formula_button_secondary_url',
        'formula_footnote',
        'banner_image',
        'faq_title',
        'faqs',
        'ingredients_heading',
        'ingredients_title',
        'ingredients_subtitle',
    ];

    protected function casts(): array
    {
        return [
            'is_variant_enabled' => 'boolean',
            'is_active' => 'boolean',
            'is_combo' => 'boolean',
            'is_featured' => 'boolean',
            'base_price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'bottom_price' => 'decimal:2',
            'low_stock_threshold' => 'integer',
            'expiry_alert_days' => 'integer',
            'reorder_cycle_days' => 'integer',
            'shipping_price' => 'decimal:2',
            'published_at' => 'datetime',
            'variant_types' => 'array',
            'tags' => 'array',
            'accordion_tabs' => 'array',
            'ps_tagline_items' => 'array',
            'ps_left_cards' => 'array',
            'ps_right_cards' => 'array',
            'transform_results' => 'array',
            'benefits_cards' => 'array',
            'problem_cards' => 'array',
            'features_items' => 'array',
            'features_comparison_rows' => 'array',
            'formula_badges' => 'array',
            'faqs' => 'array',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class)->withTrashed();
    }

    public function taxRate(): BelongsTo
    {
        return $this->belongsTo(TaxRate::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function inventory(): HasOne
    {
        return $this->hasOne(Inventory::class)->whereNull('product_variant_id');
    }

    public function inventories(): HasMany
    {
        return $this->hasMany(Inventory::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(InventoryBatch::class);
    }

    /** Eager-loads live active unexpired batch sums with zero N+1 queries. */
    public function scopeWithLiveStock(Builder $query, ?int $minShelfDays = null): Builder
    {
        $minShelf = $minShelfDays ?? max(0, (int) Setting::get('inventory_min_dispatch_shelf_days', 0));

        return $query->with([
            'inventory',
            'variants' => fn ($q) => $q->withLiveStock($minShelf),
            'comboItems.childVariant' => fn ($q) => $q->withLiveStock($minShelf),
        ])->withSum(
            ['batches as direct_valid_batch_qty' => fn (Builder $q) => $q->whereNull('product_variant_id')->active()->notExpired($minShelf)],
            'qty_available'
        );
    }

    /**
     * Resolves live sellable stock from active unexpired inventory batches (or child components for combos).
     * Returns null when inventory tracking is disabled for the target item/components.
     */
    public function liveSellableStock(?ProductVariant $variant = null): ?int
    {
        if ($this->is_combo) {
            $this->loadMissing('comboItems.childVariant');
            $comboItems = $this->comboItems;
            if ($comboItems->isEmpty()) {
                return 0;
            }

            $minUnits = null;
            foreach ($comboItems as $comboItem) {
                $childVariant = $comboItem->childVariant;
                if (! $childVariant) {
                    continue;
                }

                $childAvailable = $childVariant->liveSellableStock();
                if ($childAvailable === null) {
                    continue;
                }

                $possible = intdiv($childAvailable, max(1, (int) $comboItem->quantity));
                $minUnits = $minUnits === null ? $possible : min($minUnits, $possible);
            }

            return $minUnits;
        }

        if ($variant !== null) {
            return $variant->liveSellableStock();
        }

        $variants = $this->relationLoaded('variants')
            ? $this->variants
            : $this->variants()->withLiveStock()->get();

        $activeVariants = $variants->where('is_active', true);

        if ($activeVariants->isNotEmpty()) {
            $trackedTotal = 0;
            $hasAnyTrackedVariant = false;

            foreach ($activeVariants as $activeVariant) {
                $variantQty = $activeVariant->liveSellableStock();
                if ($variantQty !== null) {
                    $hasAnyTrackedVariant = true;
                    $trackedTotal += $variantQty;
                }
            }

            if (! $hasAnyTrackedVariant) {
                return null;
            }

            return $trackedTotal + $this->directUnallocatedBatchStock();
        }

        $inv = $this->inventory;
        if (! $inv || ! $inv->track_stock) {
            return null;
        }

        if (! $inv->is_batch_tracked) {
            return max(0, (int) $inv->stock_qty - max(0, (int) $inv->reserved_qty));
        }

        return $this->directUnallocatedBatchStock();
    }

    public function isAvailableForPurchase(?ProductVariant $variant = null): bool
    {
        $stock = $this->liveSellableStock($variant);

        return $stock === null || $stock > 0;
    }

    /** Picks the canonical default active variant (attribute variant if variable, else active simple variant). */
    public function resolveDefaultActiveVariant(): ?ProductVariant
    {
        $variants = ($this->relationLoaded('variants')
            ? $this->variants
            : $this->variants()->withLiveStock()->get())
            ->where('is_active', true)
            ->sortBy([['is_default', 'desc'], ['position', 'asc'], ['id', 'asc']])
            ->values();

        $attributed = $variants->filter(fn (ProductVariant $v) => ! empty($v->attributes))->values();
        if ($attributed->isNotEmpty()) {
            return $attributed->firstWhere('is_default', true) ?: $attributed->first();
        }

        return $variants->firstWhere('is_default', true) ?: $variants->first();
    }

    private function directUnallocatedBatchStock(): int
    {
        $minShelf = max(0, (int) Setting::get('inventory_min_dispatch_shelf_days', 0));
        $inv = $this->inventory;
        $hold = $inv ? max(0, (int) $inv->unallocated_batch_qty) : 0;

        $validQty = array_key_exists('direct_valid_batch_qty', $this->attributes)
            ? (int) ($this->attributes['direct_valid_batch_qty'] ?? 0)
            : ($this->relationLoaded('batches')
                ? (int) $this->batches
                    ->filter(fn (InventoryBatch $b) => $b->product_variant_id === null && $b->isEffectivelyActive() && ! $b->isExpired($minShelf))
                    ->sum('qty_available')
                : (int) $this->batches()->whereNull('product_variant_id')->active()->notExpired($minShelf)->sum('qty_available'));

        return max(0, $validQty - $hold);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(ProductReview::class);
    }

    public function comboItems(): HasMany
    {
        return $this->hasMany(ProductComboItem::class, 'combo_product_id');
    }

    public function childVariants(): BelongsToMany
    {
        return $this->belongsToMany(ProductVariant::class, 'product_combo_items', 'combo_product_id', 'child_variant_id')
            ->withPivot('quantity')
            ->withTimestamps();
    }

    public function subscriptionPlans(): HasMany
    {
        return $this->hasMany(ProductSubscriptionPlan::class)->orderBy('sort_order')->orderBy('duration_months');
    }

    public function cashfreeDefaultPlans(): HasMany
    {
        return $this->hasMany(ProductCashfreeSubscriptionPlan::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)
            ->orderByDesc('is_primary')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function primaryImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->where('is_primary', true);
    }

    /**
     * Resolve a product image path (public asset or public storage) to a valid URL.
     */
    public static function resolveImageUrl(?string $path, ?string $fallback = null): ?string
    {
        $path = trim(str_replace('\\', '/', (string) $path));

        if ($path !== '') {
            if (Str::startsWith($path, ['http://', 'https://'])) {
                return $path;
            }

            $normalized = ltrim($path, '/');

            if (Str::startsWith($normalized, ['img/', 'assets/', 'product-details/'])) {
                return asset($normalized);
            }

            if (Str::startsWith($normalized, 'storage/')) {
                $normalized = substr($normalized, strlen('storage/'));
            }

            if ($normalized !== '' && Storage::disk('public')->exists($normalized)) {
                return route('storage.public', ['path' => $normalized]);
            }
        }

        if ($fallback !== null && $fallback !== '') {
            $fallbackNormalized = ltrim($fallback, '/');

            return Str::startsWith($fallbackNormalized, ['http://', 'https://', 'img/', 'assets/'])
                ? (Str::startsWith($fallbackNormalized, ['http://', 'https://']) ? $fallbackNormalized : asset($fallbackNormalized))
                : asset('img/'.$fallbackNormalized);
        }

        return null;
    }

    /**
     * Resolve the first candidate image path that resolves on disk or assets.
     *
     * @param  array<int, ?string>  $paths
     */
    public static function resolveFirstExistingImage(array $paths, ?string $fallback = null): ?string
    {
        foreach ($paths as $path) {
            $url = self::resolveImageUrl($path);
            if ($url !== null) {
                return $url;
            }
        }

        return self::resolveImageUrl(null, $fallback);
    }

    public function fallbackSupplementImagePath(): string
    {
        return (string) config('storefront.default_product_image', 'img/product2.png');
    }

    public function supplementCardImageUrl(): string
    {
        $fallbackRel = $this->fallbackSupplementImagePath();

        return $this->defaultCardImageUrl($fallbackRel) ?? asset($fallbackRel);
    }

    public function defaultCardImageUrl(?string $fallback = null): ?string
    {
        $fallback ??= (string) config('storefront.default_product_image', 'img/product2.png');
        $candidates = array_merge(
            [$this->card_image_path, $this->primaryImage?->image_path],
            $this->images->pluck('image_path')->all()
        );

        return self::resolveFirstExistingImage($candidates, $fallback);
    }

    public function hoverCardImageUrl(?string $fallback = null): ?string
    {
        $fallback ??= (string) config('storefront.default_product_image', 'img/product2.png');
        $secondaryImage = $this->images->where('id', '!=', $this->primaryImage?->id)->first();
        $candidates = [
            $this->card_hover_image_path,
            $secondaryImage?->image_path,
            $this->card_image_path,
            $this->primaryImage?->image_path,
        ];

        $candidates = array_merge($candidates, $this->images->pluck('image_path')->all());

        return self::resolveFirstExistingImage($candidates, $fallback);
    }

    public function adminThumbnailUrl(?string $fallback = null): ?string
    {
        $fallback ??= (string) config('storefront.default_admin_thumbnail', 'assets/images/logo-icon.png');
        $candidates = array_merge(
            [$this->primaryImage?->image_path],
            $this->images->pluck('image_path')->all(),
            [$this->card_image_path, $this->card_hover_image_path]
        );

        return self::resolveFirstExistingImage($candidates, $fallback);
    }

    /**
     * Collect distinct flavour labels from the product attribute or active variants.
     *
     * @return array<int, string>
     */
    public function availableFlavours(): array
    {
        $flavours = [];
        $productFlavour = trim((string) ($this->flavor ?? ''));
        if ($productFlavour !== '') {
            $flavours[] = $productFlavour;
        }

        $variants = $this->relationLoaded('variants')
            ? $this->variants
            : $this->variants()->where('is_active', true)->get();

        foreach ($variants as $variant) {
            if (! $variant->getAttribute('is_active')) {
                continue;
            }
            $rawAttrs = $variant->getAttribute('attributes');
            $attrs = is_array($rawAttrs) ? $rawAttrs : [];
            foreach ($attrs as $key => $value) {
                if (in_array(strtolower(trim((string) $key)), ['flavour', 'flavor'], true)) {
                    $label = trim((string) $value);
                    if ($label !== '') {
                        $flavours[] = $label;
                    }
                }
            }
        }

        return array_values(array_unique($flavours));
    }

    public function ingredients(): BelongsToMany
    {
        return $this->belongsToMany(Ingredient::class);
    }

    /**
     * Get the price to be displayed on storefront.
     * Includes GST if 'show_in_checkout' is false.
     */
    public function getDisplayPriceAttribute(): float
    {
        $price = (float) $this->base_price;

        if ($this->is_variant_enabled) {
            $activeVariants = $this->relationLoaded('variants')
                ? $this->variants->filter(fn ($v) => $v->is_active)
                : $this->variants()->where('is_active', true)->get();

            if ($activeVariants->isNotEmpty()) {
                $defaultVariant = $activeVariants->firstWhere('is_default', true) ?? $activeVariants->first();
                $price = (float) $defaultVariant->price;
            }
        }

        $taxRate = $this->taxRate;

        if ($taxRate && ! (bool) $taxRate->show_in_checkout) {
            $rate = (float) $taxRate->rate;
            $price += ($price * $rate) / 100;
        }

        return (float) round($price, 0);
    }

    /**
     * Get the compare price to be displayed on storefront.
     * Includes GST if 'show_in_checkout' is false.
     */
    public function getDisplayComparePriceAttribute(): float
    {
        $price = (float) ($this->compare_at_price ?? 0);

        if ($this->is_variant_enabled) {
            $activeVariants = $this->relationLoaded('variants')
                ? $this->variants->filter(fn ($v) => $v->is_active)
                : $this->variants()->where('is_active', true)->get();

            if ($activeVariants->isNotEmpty()) {
                $defaultVariant = $activeVariants->firstWhere('is_default', true) ?? $activeVariants->first();
                $price = (float) ($defaultVariant->compare_at_price ?? 0);
            }
        }

        if ($price <= 0) {
            return 0.0;
        }

        $taxRate = $this->taxRate;

        if ($taxRate && ! (bool) $taxRate->show_in_checkout) {
            $rate = (float) $taxRate->rate;
            $price += ($price * $rate) / 100;
        }

        return (float) round($price, 0);
    }

    public function effectiveLowStockThreshold(?ProductVariant $variant = null): int
    {
        if ($variant) {
            $variantThreshold = $variant->relationLoaded('inventory')
                ? $variant->inventory?->low_stock_threshold
                : $variant->inventory()->value('low_stock_threshold');
            if ($variantThreshold !== null) {
                return max(0, (int) $variantThreshold);
            }
        }

        if ($this->low_stock_threshold !== null) {
            return max(0, (int) $this->low_stock_threshold);
        }

        $parentThreshold = $this->relationLoaded('inventory')
            ? $this->inventory?->low_stock_threshold
            : $this->inventory()->value('low_stock_threshold');

        return max(0, (int) ($parentThreshold ?? 5));
    }

    public function effectiveExpiryAlertDays(): int
    {
        return max(1, (int) ($this->expiry_alert_days ?? 30));
    }

    public function effectiveBottomPrice(?ProductVariant $variant = null): ?float
    {
        if ($variant && $variant->bottom_price !== null) {
            return max(0.0, (float) $variant->bottom_price);
        }

        return $this->bottom_price !== null ? max(0.0, (float) $this->bottom_price) : null;
    }
}
