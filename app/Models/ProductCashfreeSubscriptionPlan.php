<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductCashfreeSubscriptionPlan extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'plan_id',
        'cashfree_plan_id',
        'cashfree_plan_version',
        'cashfree_plan_synced_at',
    ];

    protected $casts = [
        'product_id' => 'integer',
        'plan_id' => 'integer',
        'cashfree_plan_version' => 'integer',
        'cashfree_plan_synced_at' => 'datetime',
    ];

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ProductSubscriptionPlan::class, 'plan_id');
    }
}
