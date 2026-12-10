<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RefundApiLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id',
        'order_return_id',
        'payment_id',
        'provider',
        'direction',
        'action',
        'gateway_order_id',
        'gateway_payment_id',
        'gateway_refund_id',
        'merchant_refund_id',
        'amount',
        'currency',
        'http_method',
        'endpoint',
        'http_status',
        'status',
        'error_code',
        'error_message',
        'request_payload',
        'response_payload',
        'duration_ms',
        'initiated_by',
        'resolved_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'http_status' => 'integer',
            'duration_ms' => 'integer',
            'request_payload' => 'array',
            'response_payload' => 'array',
            'resolved_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderReturn(): BelongsTo
    {
        return $this->belongsTo(OrderReturn::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function initiatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'initiated_by');
    }
}
