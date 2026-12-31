@extends('layouts.admin')
@php
    $title = 'Reviews & Ratings';
    $subTitle = 'Ecommerce / Reviews';
    $adminUser = auth('admin')->user();
    $isSuperAdmin = $adminUser?->hasRole('Super Admin', 'admin') ?? false;
    $canManage = $isSuperAdmin || ($adminUser?->checkPermissionTo('manage moderation', 'admin') ?? false);
    $canViewCustomers = $isSuperAdmin
        || ($adminUser?->checkPermissionTo('view customers', 'admin') ?? false)
        || ($adminUser?->checkPermissionTo('manage customers', 'admin') ?? false);
    $hasFilters = request()->anyFilled(['search', 'product_id', 'rating', 'status', 'reply_status']);
@endphp

@section('content')
    @if ($errors->has('admin_reply'))
        <div class="alert alert-danger">{{ $errors->first('admin_reply') }}</div>
    @endif

    {{-- Compact KPI strip --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">Total Reviews</div>
                        <h5 class="mb-0 fw-bold text-dark">{{ number_format((int) ($summary->total ?? 0)) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-primary-100 text-primary-600 d-inline-flex align-items-center justify-content-center">
                        <iconify-icon icon="solar:chat-square-like-bold" class="text-xl"></iconify-icon>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">Published</div>
                        <h5 class="mb-0 fw-bold text-success-600">{{ number_format((int) ($summary->published ?? 0)) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-success-100 text-success-600 d-inline-flex align-items-center justify-content-center">
                        <iconify-icon icon="solar:check-circle-bold" class="text-xl"></iconify-icon>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">Hidden</div>
                        <h5 class="mb-0 fw-bold text-danger-600">{{ number_format((int) ($summary->hidden ?? 0)) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-danger-100 text-danger-600 d-inline-flex align-items-center justify-content-center">
                        <iconify-icon icon="solar:eye-closed-bold" class="text-xl"></iconify-icon>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">Avg Rating</div>
                        <h5 class="mb-0 fw-bold text-dark">{{ number_format((float) ($summary->avg_rating ?? 0), 1) }} <span class="text-warning-main">★</span></h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-warning-100 text-warning-600 d-inline-flex align-items-center justify-content-center">
                        <iconify-icon icon="solar:star-bold" class="text-xl"></iconify-icon>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <div class="card border">
        <div class="card-header bg-base border-bottom py-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h5 class="card-title mb-0">Product Reviews</h5>
                    <span class="text-xs text-secondary-light">Compact list — click <strong>View</strong> to read the full comment, photos, and brand reply.</span>
                </div>
                <span class="badge bg-neutral-100 text-dark border px-3 py-2 text-xs fw-semibold">
                    Showing {{ $reviews->firstItem() ?? 0 }}–{{ $reviews->lastItem() ?? 0 }} of {{ $reviews->total() }}
                </span>
            </div>

            <form method="GET" action="{{ route('admin.ecommerce.reviews.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-4 col-xl-3">
                    <label class="form-label text-xs text-secondary-light mb-1">Search</label>
                    <input type="search" name="search" value="{{ request('search') }}" class="form-control form-control-sm"
                        placeholder="Product, customer, comment...">
                </div>
                <div class="col-6 col-md-3 col-xl-3">
                    <label class="form-label text-xs text-secondary-light mb-1">Product</label>
                    <select name="product_id" class="form-select form-select-sm">
                        <option value="">All Products</option>
                        @foreach ($products as $prod)
                            <option value="{{ $prod->id }}" @selected((int) request('product_id') === (int) $prod->id)>
                                {{ \Illuminate\Support\Str::limit($prod->name, 36) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2 col-xl-2">
                    <label class="form-label text-xs text-secondary-light mb-1">Rating</label>
                    <select name="rating" class="form-select form-select-sm">
                        <option value="">All Ratings</option>
                        @for ($r = 5; $r >= 1; $r--)
                            <option value="{{ $r }}" @selected((int) request('rating') === $r)>{{ $r }} Star{{ $r > 1 ? 's' : '' }}</option>
                        @endfor
                    </select>
                </div>
                <div class="col-6 col-md-2 col-xl-1">
                    <label class="form-label text-xs text-secondary-light mb-1">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All</option>
                        <option value="published" @selected(request('status') === 'published')>Published</option>
                        <option value="hidden" @selected(request('status') === 'hidden')>Hidden</option>
                    </select>
                </div>
                <div class="col-6 col-md-2 col-xl-1">
                    <label class="form-label text-xs text-secondary-light mb-1">Reply</label>
                    <select name="reply_status" class="form-select form-select-sm">
                        <option value="">All</option>
                        <option value="replied" @selected(request('reply_status') === 'replied')>Replied</option>
                        <option value="unreplied" @selected(request('reply_status') === 'unreplied')>Pending</option>
                    </select>
                </div>
                <div class="col-12 col-xl-2 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary-600 radius-8 flex-grow-1">Filter</button>
                    @if ($hasFilters)
                        <a href="{{ route('admin.ecommerce.reviews.index') }}" class="btn btn-sm btn-outline-secondary radius-8">Reset</a>
                    @endif
                </div>
            </form>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table bordered-table table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th style="min-width: 220px;">Product</th>
                            <th style="min-width: 170px;">Customer</th>
                            <th style="width: 130px;">Rating</th>
                            <th style="width: 165px;">Media &amp; Reply</th>
                            <th style="width: 155px;">Status</th>
                            <th style="width: 110px;">Date</th>
                            <th class="text-end" style="width: 225px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($reviews as $review)
                            @php
                                $stats = $customerStats[$review->user_id] ?? null;
                                $product = $review->product;
                                $reviewer = $review->user;
                                $primaryImage = $product
                                    ? ($product->images->where('is_primary', true)->first() ?? $product->images->first())
                                    : null;
                                $productImgUrl = $primaryImage
                                    ? asset('storage/' . $primaryImage->image_path)
                                    : asset('assets/images/logo-icon.png');
                                $mediaList = [];
                                if (!empty($review->images) && is_array($review->images)) {
                                    $mediaList = array_values(array_map(fn ($img) => asset('storage/' . $img), $review->images));
                                } elseif ($review->image_path) {
                                    $mediaList = [asset('storage/' . $review->image_path)];
                                }
                                $videoUrl = $review->video_path ? asset('storage/' . $review->video_path) : '';
                                $hasReply = filled($review->admin_reply);
                            @endphp
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <img src="{{ $productImgUrl }}" alt="" class="w-36-px h-36-px radius-8 border flex-shrink-0 object-fit-cover">
                                        <div class="min-w-0">
                                            <div class="text-sm fw-semibold text-dark text-truncate" style="max-width: 190px;" title="{{ $product?->name ?? 'Deleted product' }}">
                                                {{ $product?->name ?? 'Deleted product' }}
                                            </div>
                                            <div class="text-xs text-secondary-light">SKU: {{ $product?->sku ?? '—' }}</div>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="min-w-0">
                                        <button type="button"
                                            class="btn btn-link p-0 text-start text-sm fw-semibold text-primary-600 text-decoration-none text-truncate d-block"
                                            style="max-width: 170px;"
                                            data-bs-toggle="modal" data-bs-target="#customerModal"
                                            data-name="{{ $reviewer?->name ?? 'Deleted user' }}"
                                            data-email="{{ $reviewer?->email ?? '' }}"
                                            data-phone="{{ $reviewer?->phone ?? '' }}"
                                            data-orders="{{ (int) ($stats->orders_count ?? 0) }}"
                                            data-spent="{{ number_format((float) ($stats->total_spent ?? 0), 2) }}"
                                            data-coins="{{ (int) ($reviewer?->coins_balance ?? 0) }}"
                                            data-profile="{{ ($canViewCustomers && $review->user_id) ? route('admin.ecommerce.customers.show', $review->user_id) : '' }}">
                                            {{ $reviewer?->name ?? 'Deleted user' }}
                                        </button>
                                        <div class="text-xs text-secondary-light text-truncate" style="max-width: 170px;">
                                            {{ $reviewer?->email ?: ($reviewer?->phone ?: '—') }}
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <div class="d-inline-flex align-items-center gap-1 text-warning-main text-nowrap">
                                        @for ($i = 1; $i <= 5; $i++)
                                            @if ($i <= $review->rating)
                                                <iconify-icon icon="solar:star-bold"></iconify-icon>
                                            @else
                                                <iconify-icon icon="solar:star-outline" class="text-secondary-light"></iconify-icon>
                                            @endif
                                        @endfor
                                        <span class="text-xs fw-bold text-dark ms-1">{{ $review->rating }}/5</span>
                                    </div>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-1 flex-wrap">
                                        @if (count($mediaList) > 0)
                                            <span class="badge bg-info-100 text-info-600 px-2 py-1 text-xs d-inline-flex align-items-center gap-1">
                                                <iconify-icon icon="solar:gallery-bold"></iconify-icon> {{ count($mediaList) }}
                                            </span>
                                        @endif
                                        @if ($videoUrl)
                                            <span class="badge bg-primary-100 text-primary-600 px-2 py-1 text-xs d-inline-flex align-items-center gap-1">
                                                <iconify-icon icon="solar:play-circle-bold"></iconify-icon> Video
                                            </span>
                                        @endif
                                        @if ($hasReply)
                                            <span class="badge bg-success-100 text-success-600 px-2 py-1 text-xs">Replied</span>
                                        @else
                                            <span class="badge bg-neutral-100 text-secondary-light border px-2 py-1 text-xs">No reply</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center gap-2 text-nowrap">
                                        @if ($canManage)
                                            <div class="form-check form-switch py-0 mb-0">
                                                <input class="form-check-input review-toggle" type="checkbox"
                                                    {{ $review->is_active ? 'checked' : '' }}
                                                    data-id="{{ $review->id }}"
                                                    data-url="{{ route('admin.ecommerce.reviews.update', $review) }}"
                                                    data-token="{{ csrf_token() }}"
                                                    aria-label="Toggle publish status">
                                            </div>
                                        @endif
                                        <span class="badge review-badge-{{ $review->id }} {{ $review->is_active ? 'bg-success-100 text-success-600' : 'bg-danger-100 text-danger-600' }} px-2 py-1 text-xs">
                                            {{ $review->is_active ? 'Published' : 'Hidden' }}
                                        </span>
                                    </div>
                                </td>
                                <td class="text-xs text-secondary-light text-nowrap">
                                    {{ optional($review->created_at)->format('d M Y') ?? '—' }}
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                        <button type="button"
                                            class="btn btn-sm btn-outline-secondary radius-8 d-inline-flex align-items-center gap-1 px-2"
                                            data-bs-toggle="modal" data-bs-target="#viewReviewModal"
                                            data-product-name="{{ $product?->name ?? 'Deleted product' }}"
                                            data-product-sku="{{ $product?->sku ?? '—' }}"
                                            data-product-img="{{ $productImgUrl }}"
                                            data-customer="{{ $reviewer?->name ?? 'Deleted user' }}"
                                            data-email="{{ $reviewer?->email ?? '' }}"
                                            data-rating="{{ (int) $review->rating }}"
                                            data-comment="{{ $review->comment ?? '' }}"
                                            data-date="{{ optional($review->created_at)->format('d M Y, h:i A') ?? '—' }}"
                                            data-status="{{ $review->is_active ? 'Published' : 'Hidden' }}"
                                            data-reply="{{ $review->admin_reply ?? '' }}"
                                            data-replied-at="{{ optional($review->admin_replied_at)->format('d M Y') ?? '' }}"
                                            data-media="{{ json_encode($mediaList) }}"
                                            data-video="{{ $videoUrl }}"
                                            data-reply-action="{{ route('admin.ecommerce.reviews.reply', $review) }}"
                                            data-can-manage="{{ $canManage ? '1' : '0' }}">
                                            <iconify-icon icon="solar:eye-linear"></iconify-icon> View
                                        </button>

                                        @if ($canManage)
                                            <button type="button"
                                                class="btn btn-sm btn-outline-primary-600 radius-8 d-inline-flex align-items-center gap-1 px-2"
                                                data-bs-toggle="modal" data-bs-target="#replyModal"
                                                data-action="{{ route('admin.ecommerce.reviews.reply', $review) }}"
                                                data-customer="{{ $reviewer?->name ?? 'Deleted user' }}"
                                                data-comment="{{ $review->comment ?? '' }}"
                                                data-reply="{{ $review->admin_reply ?? '' }}">
                                                <iconify-icon icon="solar:chat-round-dots-linear"></iconify-icon>
                                                {{ $hasReply ? 'Edit reply' : 'Reply' }}
                                            </button>

                                            <form method="POST" action="{{ route('admin.ecommerce.reviews.destroy', $review) }}" class="d-inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="btn btn-sm btn-outline-danger-600 radius-8 d-inline-flex align-items-center px-2"
                                                    title="Delete review"
                                                    aria-label="Delete review"
                                                    onclick="return confirm('Delete this review permanently?')">
                                                    <iconify-icon icon="mingcute:delete-2-line"></iconify-icon>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center py-5 text-secondary-light">
                                    <iconify-icon icon="solar:chat-square-outline" class="text-3xl d-block mx-auto mb-2"></iconify-icon>
                                    No product reviews found matching your filters.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if ($reviews->hasPages())
            <div class="card-footer bg-base border-top py-3 px-4">
                @include('admin.partials.pagination', ['items' => $reviews])
            </div>
        @endif
    </div>

    {{-- Separate Review View Modal --}}
    <div class="modal fade" id="viewReviewModal" tabindex="-1" aria-labelledby="viewReviewModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="d-flex align-items-center gap-3 min-w-0">
                        <img alt="" id="viewReviewProductImg" class="w-44-px h-44-px radius-8 border object-fit-cover flex-shrink-0">
                        <div class="min-w-0">
                            <h6 class="modal-title mb-0 text-truncate" id="viewReviewModalLabel" data-fill="product-name">Review</h6>
                            <span class="text-xs text-secondary-light" data-fill="product-sku"></span>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 pb-3 mb-3 border-bottom">
                        <div>
                            <div class="fw-semibold text-dark text-sm" data-fill="customer"></div>
                            <div class="text-xs text-secondary-light" data-fill="meta"></div>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="text-warning-main fw-bold text-sm" data-fill="stars"></span>
                            <span class="badge text-xs px-2 py-1" data-fill="status"></span>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="text-xs fw-semibold text-secondary-light text-uppercase mb-2">Customer Comment</div>
                        <div class="p-3 radius-10 bg-neutral-50 border text-sm text-dark" style="white-space: pre-line; line-height: 1.65;" data-fill="comment"></div>
                    </div>

                    <div id="viewReviewMediaWrap" class="mb-3 d-none">
                        <div class="text-xs fw-semibold text-secondary-light text-uppercase mb-2">Attached Media</div>
                        <div id="viewReviewMedia" class="d-flex flex-wrap gap-2"></div>
                    </div>

                    <div id="viewReviewReplyWrap" class="d-none p-3 radius-10 border-start border-3 border-primary-600 bg-primary-50">
                        <div class="text-xs fw-semibold text-primary-600 mb-1" data-fill="reply-header">Brand Reply</div>
                        <div class="text-sm text-dark" style="white-space: pre-line;" data-fill="reply"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary radius-8" data-bs-dismiss="modal">Close</button>
                    <button type="button" class="btn btn-sm btn-primary-600 radius-8 d-none" id="viewReviewReplyBtn">
                        <iconify-icon icon="solar:chat-round-dots-linear" class="me-1"></iconify-icon> Reply
                    </button>
                </div>
            </div>
        </div>
    </div>

    {{-- Reply modal --}}
    <div class="modal fade" id="replyModal" tabindex="-1" aria-labelledby="replyModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="#" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h6 class="modal-title" id="replyModalLabel">Reply to <span data-fill="customer"></span></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="p-3 radius-8 bg-neutral-50 border text-sm text-secondary-light mb-3" style="max-height: 150px; overflow-y: auto; white-space: pre-line;" data-fill="comment"></div>
                    <label for="admin_reply" class="form-label fw-semibold text-sm">Your reply</label>
                    <textarea id="admin_reply" name="admin_reply" rows="4" maxlength="2000" class="form-control"></textarea>
                    <small class="text-xs text-secondary-light">Leave empty and save to remove an existing reply.</small>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary radius-8" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-sm btn-primary-600 radius-8">Save reply</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Customer details modal --}}
    <div class="modal fade" id="customerModal" tabindex="-1" aria-labelledby="customerModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title" id="customerModalLabel" data-fill="name"></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <dl class="row mb-0 text-sm">
                        <dt class="col-5 text-secondary-light">Email</dt><dd class="col-7 text-break" data-fill="email"></dd>
                        <dt class="col-5 text-secondary-light">Phone</dt><dd class="col-7" data-fill="phone"></dd>
                        <dt class="col-5 text-secondary-light">Orders</dt><dd class="col-7" data-fill="orders"></dd>
                        <dt class="col-5 text-secondary-light">Total spent</dt><dd class="col-7" data-fill="spent"></dd>
                        <dt class="col-5 text-secondary-light">NB Coins</dt><dd class="col-7" data-fill="coins"></dd>
                    </dl>
                </div>
                <div class="modal-footer">
                    <a href="#" class="btn btn-sm btn-outline-primary-600 radius-8 d-none" data-fill="profile">View full profile</a>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.review-toggle').forEach(function(toggle) {
                toggle.addEventListener('change', function() {
                    const id = this.dataset.id;
                    const url = this.dataset.url;
                    const token = this.dataset.token;
                    const isActive = this.checked ? 1 : 0;
                    const badge = document.querySelector('.review-badge-' + id);

                    fetch(url, {
                        method: 'PUT',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': token,
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({ is_active: isActive }),
                    })
                    .then(res => res.json())
                    .then(data => {
                        if (data.success && badge) {
                            if (data.is_active) {
                                badge.className = 'badge review-badge-' + id + ' bg-success-100 text-success-600 px-2 py-1 text-xs';
                                badge.textContent = 'Published';
                            } else {
                                badge.className = 'badge review-badge-' + id + ' bg-danger-100 text-danger-600 px-2 py-1 text-xs';
                                badge.textContent = 'Hidden';
                            }
                        }
                    })
                    .catch(() => {
                        toggle.checked = !toggle.checked;
                        alert('Failed to update review status. Please try again.');
                    });
                });
            });

            // Separate View modal (textContent & safe DOM creation only — zero HTML injection).
            const viewModalEl = document.getElementById('viewReviewModal');
            const replyModalEl = document.getElementById('replyModal');
            let activeViewPayload = null;

            if (viewModalEl) {
                viewModalEl.addEventListener('show.bs.modal', function (event) {
                    const btn = event.relatedTarget;
                    if (!btn) return;
                    const d = btn.dataset;
                    activeViewPayload = d;

                    const prodImg = document.getElementById('viewReviewProductImg');
                    if (prodImg) prodImg.src = d.productImg || '';
                    viewModalEl.querySelector('[data-fill="product-name"]').textContent = d.productName || 'Review';
                    viewModalEl.querySelector('[data-fill="product-sku"]').textContent = 'SKU: ' + (d.productSku || '—');
                    viewModalEl.querySelector('[data-fill="customer"]').textContent = d.customer || 'Customer';
                    viewModalEl.querySelector('[data-fill="meta"]').textContent = [d.email, d.date].filter(Boolean).join(' · ');

                    const rating = Math.max(0, Math.min(5, parseInt(d.rating || '0', 10) || 0));
                    viewModalEl.querySelector('[data-fill="stars"]').textContent = '★'.repeat(rating) + '☆'.repeat(5 - rating) + ' (' + rating + '/5)';

                    const statusEl = viewModalEl.querySelector('[data-fill="status"]');
                    const isPublished = d.status === 'Published';
                    statusEl.textContent = d.status || 'Hidden';
                    statusEl.className = 'badge text-xs px-2 py-1 ' + (isPublished ? 'bg-success-100 text-success-600' : 'bg-danger-100 text-danger-600');

                    viewModalEl.querySelector('[data-fill="comment"]').textContent = d.comment || 'No comment provided.';

                    // Media attachments
                    const mediaWrap = document.getElementById('viewReviewMediaWrap');
                    const mediaGrid = document.getElementById('viewReviewMedia');
                    mediaGrid.innerHTML = '';
                    let mediaList = [];
                    try { mediaList = JSON.parse(d.media || '[]'); } catch (_) {}

                    mediaList.forEach(url => {
                        const a = document.createElement('a');
                        a.href = url;
                        a.target = '_blank';
                        a.rel = 'noopener noreferrer';
                        const img = document.createElement('img');
                        img.src = url;
                        img.alt = 'Review photo';
                        img.className = 'radius-8 border object-fit-cover';
                        img.style.width = '76px';
                        img.style.height = '76px';
                        a.appendChild(img);
                        mediaGrid.appendChild(a);
                    });

                    if (d.video) {
                        const vLink = document.createElement('a');
                        vLink.href = d.video;
                        vLink.target = '_blank';
                        vLink.rel = 'noopener noreferrer';
                        vLink.className = 'btn btn-sm btn-outline-primary-600 radius-8 align-self-center';
                        vLink.textContent = 'Open Video';
                        mediaGrid.appendChild(vLink);
                    }

                    mediaWrap.classList.toggle('d-none', mediaList.length === 0 && !d.video);

                    // Brand reply block
                    const replyWrap = document.getElementById('viewReviewReplyWrap');
                    if (d.reply) {
                        viewModalEl.querySelector('[data-fill="reply-header"]').textContent =
                            'Brand Reply' + (d.repliedAt ? ' · ' + d.repliedAt : '');
                        viewModalEl.querySelector('[data-fill="reply"]').textContent = d.reply;
                        replyWrap.classList.remove('d-none');
                    } else {
                        replyWrap.classList.add('d-none');
                    }

                    // Reply shortcut inside View modal
                    const replyShortcut = document.getElementById('viewReviewReplyBtn');
                    if (replyShortcut) {
                        if (d.canManage === '1') {
                            replyShortcut.classList.remove('d-none');
                            replyShortcut.textContent = d.reply ? 'Edit reply' : 'Reply';
                        } else {
                            replyShortcut.classList.add('d-none');
                        }
                    }
                });

                viewModalEl.addEventListener('hidden.bs.modal', function () {
                    const prodImg = document.getElementById('viewReviewProductImg');
                    if (prodImg) prodImg.removeAttribute('src');
                });

                const replyShortcut = document.getElementById('viewReviewReplyBtn');
                if (replyShortcut && replyModalEl) {
                    replyShortcut.addEventListener('click', function () {
                        if (!activeViewPayload) return;
                        const viewInstance = bootstrap.Modal.getInstance(viewModalEl);
                        if (viewInstance) viewInstance.hide();
                        replyModalEl.querySelector('form').action = activeViewPayload.replyAction;
                        replyModalEl.querySelector('[data-fill="customer"]').textContent = activeViewPayload.customer || '';
                        replyModalEl.querySelector('[data-fill="comment"]').textContent = activeViewPayload.comment || 'No comment';
                        replyModalEl.querySelector('textarea').value = activeViewPayload.reply || '';
                        bootstrap.Modal.getOrCreateInstance(replyModalEl).show();
                    });
                }
            }

            // Reply modal: fill from the clicked button (textContent only, no HTML injection).
            if (replyModalEl) {
                replyModalEl.addEventListener('show.bs.modal', function (event) {
                    const btn = event.relatedTarget;
                    if (!btn) return;
                    replyModalEl.querySelector('form').action = btn.dataset.action;
                    replyModalEl.querySelector('[data-fill="customer"]').textContent = btn.dataset.customer || '';
                    replyModalEl.querySelector('[data-fill="comment"]').textContent = btn.dataset.comment || 'No comment';
                    replyModalEl.querySelector('textarea').value = btn.dataset.reply || '';
                });
            }

            // Customer popup.
            const customerModal = document.getElementById('customerModal');
            if (customerModal) {
                customerModal.addEventListener('show.bs.modal', function (event) {
                    const btn = event.relatedTarget;
                    if (!btn) return;
                    const d = btn.dataset;
                    const set = (key, value) => {
                        customerModal.querySelector('[data-fill="' + key + '"]').textContent = value || '—';
                    };
                    set('name', d.name);
                    set('email', d.email);
                    set('phone', d.phone);
                    set('orders', d.orders);
                    set('spent', d.spent ? '₹' + d.spent : '');
                    set('coins', d.coins);
                    const profile = customerModal.querySelector('a[data-fill="profile"]');
                    if (d.profile) {
                        profile.href = d.profile;
                        profile.classList.remove('d-none');
                    } else {
                        profile.classList.add('d-none');
                    }
                });
            }
        });
    </script>
@endsection
