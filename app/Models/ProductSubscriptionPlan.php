<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductSubscriptionPlan extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'duration_months',
        'month_1_price',
        'recurring_price',
        'badge_text',
        'free_gift_variant_id',
        'free_gift_label',
        'is_active',
        'sort_order',
        'cashfree_plan_id',
        'cashfree_plan_version',
        'cashfree_plan_synced_at',
    ];

    protected $casts = [
        'duration_months' => 'integer',
        'month_1_price' => 'decimal:2',
        'recurring_price' => 'decimal:2',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
        'cashfree_plan_version' => 'integer',
        'cashfree_plan_synced_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function freeGiftVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'free_gift_variant_id');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(ProductSubscription::class, 'plan_id');
    }

    public function cashfreeProductPlans(): HasMany
    {
        return $this->hasMany(ProductCashfreeSubscriptionPlan::class, 'plan_id');
    }

    public function expectedCashfreePlanId(?Product $product = null, ?int $versionOverride = null): string
    {
        $resolvedProductId = $this->product_id ?: $product?->id;
        $productPart = $resolvedProductId ? "PROD_{$resolvedProductId}" : 'GLOBAL';
        $version = max(1, (int) ($versionOverride ?: $this->cashfree_plan_version ?: 1));

        return "NB_{$productPart}_PLAN_{$this->id}_M{$this->duration_months}_V{$version}";
    }

    public function buildCashfreePlanPayload(Product $product, ?float $maxCycleGrossAmount = null, ?string $planIdOverride = null): array
    {
        $planId = $planIdOverride ?: (($this->product_id !== null && $this->cashfree_plan_id)
            ? $this->cashfree_plan_id
            : $this->expectedCashfreePlanId($product));
        $recurringGross = $maxCycleGrossAmount ?? (float) max($this->month_1_price, $this->recurring_price);
        $taxProfile = \App\Services\PricingService::resolveProductTaxProfile($product);
        $taxPercent = (float) ($taxProfile['tax_percent'] ?? 0);
        $isInclusive = (bool) ($taxProfile['is_price_inclusive'] ?? true);
        $recurringTotalWithTax = (! $isInclusive && $taxPercent > 0)
            ? round((float) $this->recurring_price * (1 + ($taxPercent / 100)), 2)
            : round((float) $this->recurring_price, 2);
        $month1TotalWithTax = (! $isInclusive && $taxPercent > 0)
            ? round((float) $this->month_1_price * (1 + ($taxPercent / 100)), 2)
            : round((float) $this->month_1_price, 2);

        $capAmount = round(max($recurringGross, $month1TotalWithTax, $recurringTotalWithTax), 2);
        $rawName = trim((string) preg_replace('/[^A-Za-z0-9 \-]+/', ' ', (string) $product->name));
        $cleanName = trim((string) preg_replace('/\s+/', ' ', $rawName));
        if ($cleanName === '') {
            $cleanName = 'Product '.($product->id ?? 'Plan');
        }
        $suffix = " {$this->duration_months} Months";
        $maxBaseLen = max(8, 40 - strlen($suffix));
        $planName = trim(mb_substr($cleanName, 0, $maxBaseLen)).$suffix;

        return [
            'plan_id' => $planId,
            'plan_name' => $planName,
            'plan_type' => 'PERIODIC',
            'plan_currency' => 'INR',
            'plan_recurring_amount' => $recurringTotalWithTax,
            'plan_max_amount' => $capAmount,
            'plan_max_cycles' => (int) $this->duration_months,
            'plan_intervals' => 1,
            'plan_interval_type' => 'MONTH',
            'plan_note' => "NutriBuddy {$this->duration_months} month AutoPay subscription",
        ];
    }

    public function calculateTotal(float $comparePrice = 0): array
    {
        $months = (int) $this->duration_months;
        $m1 = (float) $this->month_1_price;
        $rec = (float) $this->recurring_price;
        $total = $m1 + ($rec * max(0, $months - 1));
        $mrpTotal = ($comparePrice > 0 ? $comparePrice : $m1) * $months;
        $saving = max(0, $mrpTotal - $total);

        return [
            'months' => $months,
            'total' => round($total, 2),
            'mrp_total' => round($mrpTotal, 2),
            'saving' => round($saving, 2),
        ];
    }
}
