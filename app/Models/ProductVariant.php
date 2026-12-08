<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class ProductVariant extends Model
{
    use HasFactory;

    protected $appends = ['display_price', 'display_compare_price'];

    protected $fillable = [
        'product_id',
        'name',
        'sku',
        'attributes',
        'price',
        'compare_at_price',
        'cost_price',
        'bottom_price',
        'currency',
        'is_default',
        'is_active',
        'position',
        'image_path',
    ];

    protected function casts(): array
    {
        return [
            'attributes' => 'array',
            'price' => 'decimal:2',
            'compare_at_price' => 'decimal:2',
            'cost_price' => 'decimal:2',
            'bottom_price' => 'decimal:2',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'position' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function inventory(): HasOne
    {
        return $this->hasOne(Inventory::class);
    }

    public function batches(): HasMany
    {
        return $this->hasMany(InventoryBatch::class, 'product_variant_id');
    }

    public function comboItems(): HasMany
    {
        return $this->hasMany(ProductComboItem::class, 'child_variant_id');
    }

    /** Eager-loads SKU inventory row + live active unexpired batch sum & count in a single query. */
    public function scopeWithLiveStock(Builder $query, ?int $minShelfDays = null): Builder
    {
        $minShelf = $minShelfDays ?? max(0, (int) Setting::get('inventory_min_dispatch_shelf_days', 0));

        return $query
            ->with('inventory')
            ->withSum(['batches as valid_batch_qty' => fn (Builder $q) => $q->active()->notExpired($minShelf)], 'qty_available')
            ->withCount(['batches as active_batches_count' => fn (Builder $q) => $q->active()->notExpired($minShelf)->where('qty_available', '>', 0)]);
    }

    /** Returns live sellable stock for this variant, or null when inventory tracking is disabled. */
    public function liveSellableStock(): ?int
    {
        $inv = $this->inventory;
        if (! $inv || ! $inv->track_stock) {
            return null;
        }

        if (! $inv->is_batch_tracked) {
            return max(0, (int) $inv->stock_qty - max(0, (int) $inv->reserved_qty));
        }

        $minShelf = max(0, (int) Setting::get('inventory_min_dispatch_shelf_days', 0));

        $validQty = array_key_exists('valid_batch_qty', $this->attributes)
            ? (int) ($this->attributes['valid_batch_qty'] ?? 0)
            : ($this->relationLoaded('batches')
                ? (int) $this->batches
                    ->filter(fn (InventoryBatch $b) => $b->isEffectivelyActive() && ! $b->isExpired($minShelf))
                    ->sum('qty_available')
                : (int) $this->batches()->active()->notExpired($minShelf)->sum('qty_available'));

        return max(0, $validQty - max(0, (int) $inv->unallocated_batch_qty));
    }

    public function isAvailableForPurchase(): bool
    {
        $stock = $this->liveSellableStock();

        return $stock === null || $stock > 0;
    }

    /** Returns live sellable stock summed from active unexpired batches (minus unallocated order holds). */
    public function getCombinedBatchStockAttribute(): int
    {
        return $this->liveSellableStock() ?? 0;
    }

    public function getActiveBatchesCountAttribute(): int
    {
        if (array_key_exists('active_batches_count', $this->attributes)) {
            return (int) ($this->attributes['active_batches_count'] ?? 0);
        }

        if ($this->relationLoaded('batches')) {
            return $this->batches->filter(fn (InventoryBatch $b) => $b->is_active && ! $b->isExpired() && $b->qty_available > 0 && ($b->manufacturingBatch?->is_active ?? true))->count();
        }

        return (int) $this->batches()->active()->notExpired()->where('qty_available', '>', 0)->count();
    }

    /**
     * Get the price to be displayed on storefront.
     * Includes GST if 'show_in_checkout' is false.
     */
    public function getDisplayPriceAttribute(): float
    {
        $price = (float) $this->price;
        $taxRate = $this->product->taxRate;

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
        if ($price <= 0) {
            return 0.0;
        }

        $taxRate = $this->product->taxRate;

        if ($taxRate && ! (bool) $taxRate->show_in_checkout) {
            $rate = (float) $taxRate->rate;
            $price += ($price * $rate) / 100;
        }

        return (float) round($price, 0);
    }

    public function effectiveBottomPrice(): ?float
    {
        if ($this->bottom_price !== null) {
            return max(0.0, (float) $this->bottom_price);
        }

        return $this->product?->bottom_price !== null
            ? max(0.0, (float) $this->product->bottom_price)
            : null;
    }

    public function effectiveLowStockThreshold(): int
    {
        $invThreshold = $this->relationLoaded('inventory')
            ? $this->inventory?->low_stock_threshold
            : $this->inventory()->value('low_stock_threshold');

        if ($invThreshold !== null) {
            return max(0, (int) $invThreshold);
        }

        return max(0, (int) ($this->product?->low_stock_threshold ?? 5));
    }
}
