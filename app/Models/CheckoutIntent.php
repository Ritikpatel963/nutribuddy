<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CheckoutIntent extends Model
{
    use HasFactory;

    protected $fillable = [
        'uuid',
        'user_id',
        'payment_method',
        'status',
        'gateway_order_ref',
        'gateway_session_id',
        'razorpay_order_id',
        'amount',
        'currency',
        'payload_snapshot',
        'failure_reason',
        'order_id',
        'expires_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'payload_snapshot' => 'array',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
