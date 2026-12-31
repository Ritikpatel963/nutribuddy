<?php

namespace App\Http\Controllers\Admin\Content;

use App\Http\Controllers\Admin\ResourceIndexFallbacks;
use App\Http\Controllers\Admin\ResourceWritesDisabled;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Content\ReplyProductReviewRequest;
use App\Http\Requests\Admin\Content\UpdateProductReviewStatusRequest;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductReview;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    use ResourceIndexFallbacks;
    use ResourceWritesDisabled;

    public function index(Request $request)
    {
        $baseQuery = ProductReview::query()->whereNull('video_path');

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

        if ($request->input('reply_status') === 'replied') {
            $query->whereNotNull('admin_reply')->where('admin_reply', '!=', '');
        } elseif ($request->input('reply_status') === 'unreplied') {
            $query->where(fn ($q) => $q->whereNull('admin_reply')->orWhere('admin_reply', ''));
        }

        $reviews = $query->orderByDesc('created_at')->paginate(15)->withQueryString();

        // One query for the customer popup: order count and spend per reviewer (cancelled orders excluded).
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

        return view('admin.content.reviews.index', compact('reviews', 'customerStats', 'products', 'summary'));
    }

    public function update(UpdateProductReviewStatusRequest $request, ProductReview $review)
    {
        $review->update([
            'is_active' => $request->boolean('is_active'),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'is_active' => $review->is_active,
            ]);
        }

        return redirect()->back()->with('success', 'Review status updated successfully.');
    }

    public function reply(ReplyProductReviewRequest $request, ProductReview $review)
    {
        $reply = trim((string) $request->validated('admin_reply'));
        $hasReply = $reply !== '';

        $review->update([
            'admin_reply' => $hasReply ? $reply : null,
            'admin_replied_at' => $hasReply ? now() : null,
            'admin_replied_by' => $hasReply ? $request->user('admin')->id : null,
        ]);

        $message = $hasReply ? 'Reply saved successfully.' : 'Reply removed.';

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $message]);
        }

        return redirect()->back()->with('success', $message);
    }

    public function destroy(ProductReview $review)
    {
        $review->delete();

        return redirect()->back()->with('success', 'Review deleted successfully.');
    }
}
