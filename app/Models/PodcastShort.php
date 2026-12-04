<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class PodcastShort extends Model
{
    protected $fillable = [
        'title',
        'youtube_url',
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

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(
            PodcastShortCategory::class,
            'podcast_short_category_links',
            'podcast_short_id',
            'podcast_short_category_id'
        );
    }

    public function getYoutubeIdAttribute(): ?string
    {
        return PodcastEpisode::extractYoutubeId($this->youtube_url);
    }

    public function getEmbedUrlAttribute(): ?string
    {
        return $this->youtube_id
            ? 'https://www.youtube-nocookie.com/embed/'.$this->youtube_id
            : null;
    }
}
