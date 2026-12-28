<?php

namespace App\Services\Storefront;

use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductReview;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

class TestimonialPageService
{
    public const TEXT_PER_PAGE = 9;

    public const VIDEO_PER_PAGE = 6;

    /** @return array<string, mixed> */
    public function build(Request $request): array
    {
        $sort = (string) $request->query('sort', 'latest');
        if (! in_array($sort, ['latest', 'positive', 'negative'], true)) {
            $sort = 'latest';
        }

        $productId = max(0, $request->integer('product_id'));
        $productId = $productId > 0 ? $productId : null;

        $products = Product::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        if ($productId !== null && ! $products->contains('id', $productId)) {
            $productId = null;
        }

        $summary = $this->summary($productId);
        $currentPage = max(1, $request->integer('page', 1));

        if ($currentPage === 1) {
            $featuredReview = $this->findFeaturedReview($sort, $productId);
            $featuredId = $featuredReview?->id;
            $featuredHasMedia = $featuredReview !== null
                && filled($featuredReview->image_path)
                && Storage::disk('public')->exists((string) $featuredReview->image_path);
        } else {
            $featuredReview = null;
            $featuredHasMedia = false;
            $featuredId = $this->findFeaturedReviewId($sort, $productId);
        }

        $textReviews = $this->paginatedTextReviews($request, $sort, $productId, $featuredId);
        $videoReviews = $this->paginatedVideoReviews($request, $sort, $productId);

        $verifiedUserIds = $this->resolveVerifiedUserIds(
            collect([$featuredReview])
                ->concat($textReviews->items())
                ->concat($videoReviews->items())
                ->filter()
        );

        return [
            'sort' => $sort,
            'productId' => $productId,
            'products' => $products,
            'summary' => $summary,
            'featuredReview' => $featuredReview,
            'featuredHasMedia' => $featuredHasMedia,
            'textReviews' => $textReviews,
            'videoReviews' => $videoReviews,
            'verifiedUserIds' => $verifiedUserIds,
        ];
    }

    /** @return array{totalReviews: int, displayAvg: string, ratingDistribution: list<array{star: int, count: int, percent: float}>} */
    private function summary(?int $productId): array
    {
        $cacheKey = 'testimonials:summary:v1:'.($productId ?? 'all');

        return Cache::remember($cacheKey, now()->addMinutes(5), function () use ($productId): array {
            $grouped = ProductReview::query()
                ->where('is_active', true)
                ->when($productId !== null, fn (Builder $query) => $query->where('product_id', $productId))
                ->selectRaw('rating, COUNT(*) as aggregate')
                ->groupBy('rating')
                ->pluck('aggregate', 'rating');

            $totalReviews = (int) $grouped->sum();
            $weightedSum = 0;
            foreach ([5, 4, 3, 2, 1] as $star) {
                $weightedSum += $star * (int) ($grouped[$star] ?? 0);
            }

            $avg = $totalReviews > 0 ? round($weightedSum / $totalReviews, 1) : 0.0;

            $ratingDistribution = [];
            foreach ([5, 4, 3, 2, 1] as $star) {
                $starCount = (int) ($grouped[$star] ?? 0);
                $ratingDistribution[] = [
                    'star' => $star,
                    'count' => $starCount,
                    'percent' => $totalReviews > 0 ? round(($starCount / $totalReviews) * 100, 1) : 0.0,
                ];
            }

            return [
                'totalReviews' => $totalReviews,
                'displayAvg' => number_format($avg, 1),
                'ratingDistribution' => $ratingDistribution,
            ];
        });
    }

    private function findFeaturedReview(string $sort, ?int $productId): ?ProductReview
    {
        $id = $this->findFeaturedReviewId($sort, $productId);
        if ($id === null) {
            return null;
        }

        return ProductReview::query()
            ->with(['user:id,name', 'product:id,name,slug'])
            ->find($id);
    }

    private function findFeaturedReviewId(string $sort, ?int $productId): ?int
    {
        $query = ProductReview::query()
            ->where('is_active', true)
            ->whereNull('video_path')
            ->when($productId !== null, fn (Builder $q) => $q->where('product_id', $productId))
            ->orderByRaw("CASE WHEN image_path IS NOT NULL AND image_path != '' THEN 0 ELSE 1 END");

        $this->applySort($query, $sort);
        $candidates = $query->limit(3)->get(['id', 'image_path']);

        if ($candidates->isEmpty()) {
            return null;
        }

        foreach ($candidates as $candidate) {
            if (filled($candidate->image_path) && Storage::disk('public')->exists((string) $candidate->image_path)) {
                return (int) $candidate->id;
            }
        }

        return (int) $candidates->first()->id;
    }

    private function paginatedTextReviews(
        Request $request,
        string $sort,
        ?int $productId,
        ?int $excludeId
    ): LengthAwarePaginator {
        $query = ProductReview::query()
            ->with(['user:id,name', 'product:id,name,slug'])
            ->where('is_active', true)
            ->whereNull('video_path')
            ->when($productId !== null, fn (Builder $q) => $q->where('product_id', $productId))
            ->when($excludeId !== null, fn (Builder $q) => $q->where('id', '!=', $excludeId));

        $this->applySort($query, $sort);

        return $query->paginate(self::TEXT_PER_PAGE, ['*'], 'page')
            ->appends($request->except('page'))
            ->fragment('textReviewsSection');
    }

    private function paginatedVideoReviews(
        Request $request,
        string $sort,
        ?int $productId
    ): LengthAwarePaginator {
        $query = ProductReview::query()
            ->with(['user:id,name', 'product:id,name,slug'])
            ->where('is_active', true)
            ->whereNotNull('video_path')
            ->where('video_path', '!=', '')
            ->when($productId !== null, fn (Builder $q) => $q->where('product_id', $productId));

        $this->applySort($query, $sort);

        return $query->paginate(self::VIDEO_PER_PAGE, ['*'], 'vpage')
            ->appends($request->except('vpage'))
            ->fragment('videoReviewsSection');
    }

    private function applySort(Builder $query, string $sort): void
    {
        if ($sort === 'positive') {
            $query->orderByDesc('rating')->orderByDesc('created_at')->orderByDesc('id');
        } elseif ($sort === 'negative') {
            $query->orderBy('rating')->orderByDesc('created_at')->orderByDesc('id');
        } else {
            $query->orderByDesc('created_at')->orderByDesc('id');
        }
    }

    /**
     * Resolve verified-buyer status only for the reviews visible on the current page.
     *
     * @param  Collection<int, ProductReview>  $reviews
     * @return list<int>
     */
    private function resolveVerifiedUserIds(Collection $reviews): array
    {
        $userIds = $reviews->pluck('user_id')->filter()->unique()->values();
        if ($userIds->isEmpty()) {
            return [];
        }

        $productIds = $reviews->pluck('product_id')->filter()->unique()->values();

        return OrderItem::query()
            ->when($productIds->isNotEmpty(), fn (Builder $q) => $q->whereIn('product_id', $productIds))
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->whereIn('orders.user_id', $userIds)
            ->whereIn('orders.status', ['delivered', 'completed'])
            ->distinct()
            ->pluck('orders.user_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }
}
