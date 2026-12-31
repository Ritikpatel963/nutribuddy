<?php

namespace App\Http\Controllers\Admin\Content;

use App\Http\Controllers\Admin\ResourceIndexFallbacks;
use App\Http\Controllers\Admin\ResourceWritesDisabled;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Content\UpdateProductReviewStatusRequest;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductReview;
use Illuminate\Http\Request;

class VideoReviewController extends Controller
{
    use ResourceIndexFallbacks;
    use ResourceWritesDisabled;

    public function index(Request $request)
    {
        $baseQuery = ProductReview::query()->whereNotNull('video_path');

        // Single aggregate query for top KPI strip.
        $summary = (clone $baseQuery)
            ->selectRaw('COUNT(*) as total, COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) as published, COALESCE(SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END), 0) as hidden, COALESCE(AVG(rating), 0) as avg_rating')
            ->first();

        $query = (clone $baseQuery)->with([
            'product:id,name,sku',
            'product.images:id,product_id,image_path,is_primary',
            'user:id,name,email,phone,coins_balance',
        ]);

        if ($request->filled('search')) {
            $term = trim((string) $request->input('search'));
            $query->where(function ($q) use ($term) {
                $q->where('comment', 'like', "%{$term}%")
                    ->orWhereHas('product', fn ($pq) => $pq->where('name', 'like', "%{$term}%"))
                    ->orWhereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$term}%"));
            });
        }

        if ($request->filled('product_id')) {
            $query->where('product_id', (int) $request->input('product_id'));
        }

        if ($request->filled('rating')) {
            $rating = (int) $request->input('rating');
            if ($rating >= 1 && $rating <= 5) {
                $query->where('rating', $rating);
            }
        }

        if ($request->input('status') === 'published') {
            $query->where('is_active', true);
        } elseif ($request->input('status') === 'hidden') {
            $query->where('is_active', false);
        }

        match ($request->input('sort', 'newest')) {
            'oldest' => $query->orderBy('created_at'),
            'rating_high' => $query->orderByDesc('rating')->orderByDesc('created_at'),
            'rating_low' => $query->orderBy('rating')->orderByDesc('created_at'),
            default => $query->orderByDesc('created_at'),
        };

        $allowedPerPage = [10, 15, 25, 50];
        $perPage = (int) $request->input('per_page', 15);
        if (! in_array($perPage, $allowedPerPage, true)) {
            $perPage = 15;
        }

        $reviews = $query->paginate($perPage)->withQueryString();

        $userIds = $reviews->getCollection()->pluck('user_id')->filter()->unique();
        $customerStats = $userIds->isNotEmpty()
            ? Order::query()
                ->whereIn('user_id', $userIds)
                ->where('status', '!=', 'cancelled')
                ->selectRaw("user_id, COUNT(*) as orders_count, COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN grand_total ELSE 0 END), 0) as total_spent")
                ->groupBy('user_id')
                ->get()
                ->keyBy('user_id')
            : collect();

        $products = Product::query()->orderBy('name')->get(['id', 'name']);

        return view('admin.content.video-reviews.index', compact('reviews', 'summary', 'products', 'customerStats', 'perPage'));
    }

    public function update(UpdateProductReviewStatusRequest $request, ProductReview $video_review)
    {
        $video_review->update([
            'is_active' => $request->boolean('is_active'),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'is_active' => $video_review->is_active,
            ]);
        }

        return redirect()->back()->with('success', 'Video review status updated successfully.');
    }

    public function destroy(ProductReview $video_review)
    {
        $video_review->delete();

        return redirect()->back()->with('success', 'Video review deleted successfully.');
    }
}
