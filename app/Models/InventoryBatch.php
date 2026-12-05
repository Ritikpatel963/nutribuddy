<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Physical manufacturing batch lot with mandatory manufacturing/expiry/manufacturer provenance.
 */
class InventoryBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'manufacturing_batch_id',
        'product_id',
        'product_variant_id',
        'batch_no',
        'mfg_date',
        'expiry_date',
        'manufacturer_name',
        'qty_received',
        'qty_available',
        'qty_allocated',
        'is_active',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'mfg_date' => 'date',
            'expiry_date' => 'date',
            'qty_received' => 'integer',
            'qty_available' => 'integer',
            'qty_allocated' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function manufacturingBatch(): BelongsTo
    {
        return $this->belongsTo(ManufacturingBatch::class, 'manufacturing_batch_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function productVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(OrderItemBatchAllocation::class, 'inventory_batch_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(function (Builder $q) {
                $q->whereNull('manufacturing_batch_id')
                    ->orWhereHas('manufacturingBatch', fn (Builder $mq) => $mq->where('is_active', true));
            });
    }

    public function scopeNotExpired(Builder $query, int $minShelfDays = 0): Builder
    {
        $cutoff = Carbon::today()->addDays(max(0, $minShelfDays))->toDateString();

        return $query->whereDate('expiry_date', '>', $cutoff);
    }

    public function scopeExpired(Builder $query): Builder
    {
        return $query->whereDate('expiry_date', '<=', Carbon::today()->toDateString());
    }

    public function scopeExpiringSoon(Builder $query, int $days = 30): Builder
    {
        $today = Carbon::today()->toDateString();
        $threshold = Carbon::today()->addDays(max(1, $days))->toDateString();

        return $query->whereDate('expiry_date', '>', $today)
            ->whereDate('expiry_date', '<=', $threshold);
    }

    public function isExpired(int $minShelfDays = 0): bool
    {
        if (! $this->expiry_date) {
            return true;
        }

        return $this->expiry_date->copy()->startOfDay()->lte(Carbon::today()->addDays(max(0, $minShelfDays)));
    }

    public function isEffectivelyActive(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->manufacturing_batch_id) {
            return (bool) ($this->manufacturingBatch?->is_active ?? true);
        }

        return true;
    }

    public function isExpiringSoon(int $days = 30): bool
    {
        if (! $this->expiry_date || $this->isExpired()) {
            return false;
        }

        return $this->expiry_date->copy()->startOfDay()->lte(Carbon::today()->addDays(max(1, $days)));
    }

    public function expiryStatus(int $soonDays = 30): string
    {
        if ($this->isExpired()) {
            return 'expired';
        }

        if ($this->isExpiringSoon($soonDays)) {
            return 'expiring_soon';
        }

        return 'valid';
    }
}
