<?php

namespace App\Models\Nutrition;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ParentalConsent extends Model
{
    protected $fillable = [
        'user_id',
        'child_id',
        'scope',
        'consent_version',
        'consent_text',
        'consented_at',
        'withdrawn_at',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'consented_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(Child::class);
    }
}
