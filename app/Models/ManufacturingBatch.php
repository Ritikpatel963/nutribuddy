<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Carbon;

/**
 * Shared production / manufacturing lot header covering one or multiple products/variants.
 */
class ManufacturingBatch extends Model
{
    use HasFactory;

    protected $fillable = [
        'batch_no',
        'mfg_date',
        'default_expiry_date',
        'manufacturer_name',
        'is_active',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'mfg_date' => 'date',
            'default_expiry_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(InventoryBatch::class, 'manufacturing_batch_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function allocations(): HasManyThrough
    {
        return $this->hasManyThrough(
            OrderItemBatchAllocation::class,
            InventoryBatch::class,
            'manufacturing_batch_id',
            'inventory_batch_id',
            'id',
            'id'
        );
    }

    public function isExpired(int $minShelfDays = 0): bool
    {
        if (! $this->default_expiry_date) {
            return true;
        }

        return $this->default_expiry_date->copy()->startOfDay()->lte(Carbon::today()->addDays(max(0, $minShelfDays)));
    }

    public function isExpiringSoon(int $days = 30): bool
    {
        if (! $this->default_expiry_date || $this->isExpired()) {
            return false;
        }

        return $this->default_expiry_date->copy()->startOfDay()->lte(Carbon::today()->addDays(max(1, $days)));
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
