<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use App\Models\Nutrition\Child;

class DietSubscription extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'child_id',
        'subscription_plan_id',
        'model',
        'status',
        'paused_by',
        'payment_status',
        'razorpay_order_id',
        'razorpay_payment_id',
        'amount_paid',
        'plans_remaining',
        'starts_at',
        'expires_at',
        'cancelled_at',
        'renewed_from_id',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'amount_paid' => 'decimal:2',
            'plans_remaining' => 'integer',
        ];
    }

    /**
     * A subscription that currently grants access:
     * active, paid (or free), and not expired. Free plans have expires_at = null.
     */
    public function scopeUsable($query)
    {
        return $query->where('status', 'active')
            ->whereIn('payment_status', ['paid', 'free'])
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }

    /**
     * Subscriptions that hold a child slot (active or temporarily paused, not expired).
     * Used to prevent duplicate purchases on a paused plan and ensure upgrades cancel paused mandates.
     */
    public function scopeHolding($query)
    {
        return $query->whereIn('status', ['active', 'paused'])
            ->whereIn('payment_status', ['paid', 'free'])
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(Child::class);
    }

    public function subscriptionPlan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class);
    }

    public function renewedFrom(): BelongsTo
    {
        return $this->belongsTo(DietSubscription::class, 'renewed_from_id');
    }

    public function renewals(): HasMany
    {
        return $this->hasMany(DietSubscription::class, 'renewed_from_id');
    }

    public function nutritionLead(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(NutritionLead::class);
    }

    public static function supportsPausedByColumn(): bool
    {
        try {
            return Schema::hasColumn((new static())->getTable(), 'paused_by');
        } catch (\Throwable) {
            return false;
        }
    }
}
