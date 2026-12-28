<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class ProductReview extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        $flushSummaryCache = static function (self $review): void {
            Cache::forget('testimonials:summary:v1:all');
            if ($review->product_id) {
                Cache::forget('testimonials:summary:v1:'.$review->product_id);
            }
        };

        static::saved($flushSummaryCache);
        static::deleted($flushSummaryCache);
    }

    protected $fillable = [
        'product_id',
        'user_id',
        'rating',
        'comment',
        'image_path',
        'video_path',
        'images',
        'is_active',
        'admin_reply',
        'admin_replied_at',
        'admin_replied_by',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'rating' => 'integer',
            'images' => 'array',
            'admin_replied_at' => 'datetime',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function repliedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_replied_by');
    }
}
