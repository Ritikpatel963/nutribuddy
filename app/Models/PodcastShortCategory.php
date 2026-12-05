<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

class PodcastShortCategory extends Model
{
    public const ICON_LABELS = [
        'play' => 'Play / General',
        'shield' => 'Shield (Immunity)',
        'brain' => 'Brain (Brain & Learning)',
        'bowl' => 'Bowl (Food Habits)',
        'heart' => 'Heart (Parenting)',
        'sprout' => 'Sprout (Growth & Wellness)',
        'sparkles' => 'Sparkles (Quick Tips)',
    ];

    protected $fillable = [
        'name',
        'slug',
        'icon_key',
        'sort_order',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'status' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', true);
    }

    public function shorts(): BelongsToMany
    {
        return $this->belongsToMany(
            PodcastShort::class,
            'podcast_short_category_links',
            'podcast_short_category_id',
            'podcast_short_id'
        );
    }

    public static function resolveUniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'category';
        $slug = $base;
        $suffix = 2;

        while (
            static::query()
                ->when($ignoreId !== null, fn (Builder $query) => $query->where('id', '!=', $ignoreId))
                ->where('slug', $slug)
                ->exists()
        ) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
