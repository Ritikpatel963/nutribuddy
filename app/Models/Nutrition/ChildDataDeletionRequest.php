<?php

namespace App\Models\Nutrition;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChildDataDeletionRequest extends Model
{
    protected $fillable = [
        'user_id',
        'child_id',
        'child_name_snapshot',
        'reason',
        'status',
        'requested_at',
        'processed_at',
        'processed_by',
        'summary',
    ];

    protected function casts(): array
    {
        return [
            'requested_at' => 'datetime',
            'processed_at' => 'datetime',
            'summary' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function processedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
