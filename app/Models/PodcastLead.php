<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class PodcastLead extends Model
{
    public const TYPE_QUESTION = 'question';
    public const TYPE_GUEST = 'guest';

    public const TYPES = [
        self::TYPE_QUESTION => 'Expert Question',
        self::TYPE_GUEST => 'Guest Application',
    ];

    public const STATUSES = [
        'new' => 'New',
        'reviewed' => 'Reviewed',
        'scheduled' => 'Scheduled',
        'closed' => 'Closed',
    ];

    protected $fillable = [
        'lead_type',
        'name',
        'child_age',
        'expertise',
        'email',
        'phone',
        'message',
        'status',
        'admin_note',
    ];

    public function scopeOfType(Builder $query, ?string $type): Builder
    {
        if (! $type || ! array_key_exists($type, self::TYPES)) {
            return $query;
        }

        return $query->where('lead_type', $type);
    }

    public function scopeOfStatus(Builder $query, ?string $status): Builder
    {
        if (! $status || ! array_key_exists($status, self::STATUSES)) {
            return $query;
        }

        return $query->where('status', $status);
    }

    public function isGuest(): bool
    {
        return $this->lead_type === self::TYPE_GUEST;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->lead_type] ?? ucfirst((string) $this->lead_type);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? ucfirst((string) $this->status);
    }
}
