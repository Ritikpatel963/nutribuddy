@extends('layouts.admin')
@php
    $title = 'Video Reviews';
    $subTitle = 'Ecommerce / Video Reviews';
    $adminUser = auth('admin')->user();
    $isSuperAdmin = $adminUser?->hasRole('Super Admin', 'admin') ?? false;
    $canManage = $isSuperAdmin || ($adminUser?->checkPermissionTo('manage moderation', 'admin') ?? false);
    $canViewCustomers = $isSuperAdmin
        || ($adminUser?->checkPermissionTo('view customers', 'admin') ?? false)
        || ($adminUser?->checkPermissionTo('manage customers', 'admin') ?? false);
    $hasFilters = request()->anyFilled(['search', 'product_id', 'rating', 'status', 'sort']);
@endphp

@section('content')
    {{-- Compact KPI strip --}}
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="card border h-100">
                <div class="card-body py-3 px-4 d-flex align-items-center justify-content-between">
                    <div>
                        <div class="text-xs text-secondary-light fw-medium mb-1">Total Videos</div>
                        <h5 class="mb-0 fw-bold text-dark">{{ number_format((int) ($summary->total ?? 0)) }}</h5>
                    </div>
                    <span class="w-40-px h-40-px radius-10 bg-primary-100 text-primary-600 d-inline-flex align-items-center justify-content-center">
                        <iconify-icon icon="solar:videocamera-record-bold" class="text-xl"></iconify-icon>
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
                    <h5 class="card-title mb-0">Video Reviews</h5>
                    <span class="text-xs text-secondary-light">Videos load on demand inside the preview modal so this table stays fast and compact.</span>
                </div>
                <span class="badge bg-neutral-100 text-dark border px-3 py-2 text-xs fw-semibold">
                    Showing {{ $reviews->firstItem() ?? 0 }}–{{ $reviews->lastItem() ?? 0 }} of {{ $reviews->total() }}
                </span>
            </div>

            <form method="GET" action="{{ route('admin.ecommerce.video-reviews.index') }}" class="row g-2 align-items-end">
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
                                {{ \Illuminate\Support\Str::limit($prod->name, 34) }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2 col-xl-1">
                    <label class="form-label text-xs text-secondary-light mb-1">Rating</label>
                    <select name="rating" class="form-select form-select-sm">
                        <option value="">All</option>
                        @for ($r = 5; $r >= 1; $r--)
                            <option value="{{ $r }}" @selected((int) request('rating') === $r)>{{ $r }}★</option>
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
                <div class="col-6 col-md-2 col-xl-2">
                    <label class="form-label text-xs text-secondary-light mb-1">Sort / Rows</label>
                    <div class="d-flex gap-1">
                        <select name="sort" class="form-select form-select-sm">
                            <option value="newest" @selected(request('sort', 'newest') === 'newest')>Newest</option>
                            <option value="oldest" @selected(request('sort') === 'oldest')>Oldest</option>
                            <option value="rating_high" @selected(request('sort') === 'rating_high')>Highest ★</option>
                            <option value="rating_low" @selected(request('sort') === 'rating_low')>Lowest ★</option>
                        </select>
                        <select name="per_page" class="form-select form-select-sm" style="max-width: 72px;">
                            @foreach ([10, 15, 25, 50] as $size)
                                <option value="{{ $size }}" @selected(($perPage ?? 15) === $size)>{{ $size }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="col-12 col-xl-2 d-flex gap-2">
                    <button type="submit" class="btn btn-sm btn-primary-600 radius-8 flex-grow-1">Apply</button>
                    @if ($hasFilters)
                        <a href="{{ route('admin.ecommerce.video-reviews.index') }}" class="btn btn-sm btn-outline-secondary radius-8">Reset</a>
                    @endif
                </div>
            </form>
        </div>

        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table bordered-table table-hover align-middle mb-0 w-100" id="videoReviewsTable">
                    <thead>
                        <tr>
                            <th style="min-width: 220px;">Product</th>
                            <th style="min-width: 170px;">Customer</th>
                            <th style="width: 130px;">Rating</th>
                            <th style="width: 165px;">Media</th>
                            <th style="width: 155px;">Status</th>
                            <th style="width: 115px;">Date</th>
                            <th class="text-end" style="width: 155px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($reviews as $review)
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
                                $videoUrl = $review->video_path ? asset('storage/' . $review->video_path) : '';
                                $mediaList = [];
                                if (!empty($review->images) && is_array($review->images)) {
                                    $mediaList = array_values(array_map(fn ($img) => asset('storage/' . $img), $review->images));
                                } elseif ($review->image_path) {
                                    $mediaList = [asset('storage/' . $review->image_path)];
                                }
                            @endphp
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <img src="{{ $productImgUrl }}" alt="" class="w-36-px h-36-px radius-8 border flex-shrink-0 object-fit-cover">
                                        <div class="min-w-0">
                                            <div class="text-sm fw-semibold text-dark text-truncate" style="max-width: 195px;" title="{{ $product?->name ?? 'Deleted product' }}">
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
                                <td data-order="{{ (int) $review->rating }}">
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
                                        @if ($videoUrl)
                                            <span class="badge bg-primary-100 text-primary-600 px-2 py-1 text-xs d-inline-flex align-items-center gap-1">
                                                <iconify-icon icon="solar:play-circle-bold"></iconify-icon> Video
                                            </span>
                                        @endif
                                        @if (count($mediaList) > 0)
                                            <span class="badge bg-info-100 text-info-600 px-2 py-1 text-xs d-inline-flex align-items-center gap-1">
                                                <iconify-icon icon="solar:gallery-bold"></iconify-icon> {{ count($mediaList) }}
                                            </span>
                                        @endif
                                    </div>
                                </td>
                                <td data-order="{{ $review->is_active ? 1 : 0 }}">
                                    <div class="d-flex align-items-center gap-2 text-nowrap">
                                        @if ($canManage)
                                            <div class="form-check form-switch py-0 mb-0">
                                                <input class="form-check-input review-toggle" type="checkbox"
                                                    {{ $review->is_active ? 'checked' : '' }}
                                                    data-id="{{ $review->id }}"
                                                    data-url="{{ route('admin.ecommerce.video-reviews.update', $review) }}"
                                                    data-token="{{ csrf_token() }}"
                                                    aria-label="Toggle publish status">
                                            </div>
                                        @endif
                                        <span class="badge review-badge-{{ $review->id }} {{ $review->is_active ? 'bg-success-100 text-success-600' : 'bg-danger-100 text-danger-600' }} px-2 py-1 text-xs">
                                            {{ $review->is_active ? 'Published' : 'Hidden' }}
                                        </span>
                                    </div>
                                </td>
                                <td class="text-xs text-secondary-light text-nowrap" data-order="{{ optional($review->created_at)->timestamp ?? 0 }}">
                                    {{ optional($review->created_at)->format('d M Y') ?? '—' }}
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="d-inline-flex align-items-center justify-content-end gap-1">
                                        <button type="button"
                                            class="btn btn-sm btn-outline-primary-600 radius-8 d-inline-flex align-items-center gap-1 px-2"
                                            data-bs-toggle="modal" data-bs-target="#videoPreviewModal"
                                            data-product-name="{{ $product?->name ?? 'Deleted product' }}"
                                            data-product-sku="{{ $product?->sku ?? '—' }}"
                                            data-product-img="{{ $productImgUrl }}"
                                            data-customer="{{ $reviewer?->name ?? 'Deleted user' }}"
                                            data-email="{{ $reviewer?->email ?? '' }}"
                                            data-rating="{{ (int) $review->rating }}"
                                            data-comment="{{ $review->comment ?? '' }}"
                                            data-date="{{ optional($review->created_at)->format('d M Y, h:i A') ?? '—' }}"
                                            data-status="{{ $review->is_active ? 'Published' : 'Hidden' }}"
                                            data-video="{{ $videoUrl }}"
                                            data-media="{{ json_encode($mediaList) }}">
                                            <iconify-icon icon="solar:play-circle-linear"></iconify-icon> Play
                                        </button>

                                        @if ($canManage)
                                            <form method="POST" action="{{ route('admin.ecommerce.video-reviews.destroy', $review) }}" class="d-inline">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                    class="btn btn-sm btn-outline-danger-600 radius-8 d-inline-flex align-items-center px-2"
                                                    title="Delete video review"
                                                    aria-label="Delete video review"
                                                    onclick="return confirm('Delete this video review permanently?')">
                                                    <iconify-icon icon="mingcute:delete-2-line"></iconify-icon>
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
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

    {{-- Video Preview & Review Detail Modal --}}
    <div class="modal fade" id="videoPreviewModal" tabindex="-1" aria-labelledby="videoPreviewModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <div class="d-flex align-items-center gap-3 min-w-0">
                        <img alt="" id="vrModalProductImg" class="w-44-px h-44-px radius-8 border object-fit-cover flex-shrink-0">
                        <div class="min-w-0">
                            <h6 class="modal-title mb-0 text-truncate" id="videoPreviewModalLabel" data-fill="product-name">Video Review</h6>
                            <span class="text-xs text-secondary-light" data-fill="product-sku"></span>
                        </div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-5 d-flex justify-content-center align-items-start">
                            <video id="vrModalVideo" controls playsinline preload="metadata"
                                class="w-100 radius-12 border bg-dark"
                                style="max-height: 420px; object-fit: contain;"></video>
                        </div>
                        <div class="col-md-7">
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

                            <div id="vrModalMediaWrap" class="d-none">
                                <div class="text-xs fw-semibold text-secondary-light text-uppercase mb-2">Attached Photos</div>
                                <div id="vrModalMedia" class="d-flex flex-wrap gap-2"></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <a href="#" id="vrModalDownloadLink" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary-600 radius-8 d-none">
                        Open Video in New Tab
                    </a>
                    <button type="button" class="btn btn-sm btn-outline-secondary radius-8" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Customer Details Modal --}}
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

    <style>
        #videoReviewsTable_wrapper .dt-layout-row:first-child {
            display: none;
        }
        #videoReviewsTable_wrapper .dt-layout-row:last-child {
            display: none;
        }
        #videoReviewsTable thead th {
            white-space: nowrap;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        #videoReviewsTable tbody td {
            padding-top: 10px;
            padding-bottom: 10px;
        }
    </style>

    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function() {
                // Initialize jQuery DataTables for clean column sorting while keeping server-side pagination/filters.
                if (window.jQuery && jQuery.fn.DataTable && document.getElementById('videoReviewsTable')) {
                    jQuery('#videoReviewsTable').DataTable({
                        paging: false,
                        searching: false,
                        info: false,
                        autoWidth: false,
                        order: [[5, 'desc']],
                        columnDefs: [
                            { orderable: false, targets: [3, 6] }
                        ],
                        language: {
                            emptyTable: 'No video reviews found matching your filters.'
                        }
                    });
                }

                // Event delegation so DataTables redraws never break toggles.
                document.addEventListener('change', function(event) {
                    const toggle = event.target.closest('.review-toggle');
                    if (!toggle) return;

                    const id = toggle.dataset.id;
                    const url = toggle.dataset.url;
                    const token = toggle.dataset.token;
                    const isActive = toggle.checked ? 1 : 0;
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
                        alert('Failed to update video review status. Please try again.');
                    });
                });

                // Video Preview modal: load & play video only on demand, pause & clear on close.
                const videoModal = document.getElementById('videoPreviewModal');
                const videoEl = document.getElementById('vrModalVideo');
                if (videoModal && videoEl) {
                    videoModal.addEventListener('show.bs.modal', function(event) {
                        const btn = event.relatedTarget;
                        if (!btn) return;
                        const d = btn.dataset;

                        const prodImg = document.getElementById('vrModalProductImg');
                        if (prodImg) prodImg.src = d.productImg || '';
                        videoModal.querySelector('[data-fill="product-name"]').textContent = d.productName || 'Video Review';
                        videoModal.querySelector('[data-fill="product-sku"]').textContent = 'SKU: ' + (d.productSku || '—');
                        videoModal.querySelector('[data-fill="customer"]').textContent = d.customer || 'Customer';
                        videoModal.querySelector('[data-fill="meta"]').textContent = [d.email, d.date].filter(Boolean).join(' · ');

                        const rating = Math.max(0, Math.min(5, parseInt(d.rating || '0', 10) || 0));
                        videoModal.querySelector('[data-fill="stars"]').textContent = '★'.repeat(rating) + '☆'.repeat(5 - rating) + ' (' + rating + '/5)';

                        const statusEl = videoModal.querySelector('[data-fill="status"]');
                        const isPublished = d.status === 'Published';
                        statusEl.textContent = d.status || 'Hidden';
                        statusEl.className = 'badge text-xs px-2 py-1 ' + (isPublished ? 'bg-success-100 text-success-600' : 'bg-danger-100 text-danger-600');

                        videoModal.querySelector('[data-fill="comment"]').textContent = d.comment || 'No comment provided.';

                        videoEl.src = d.video || '';
                        videoEl.load();

                        const dl = document.getElementById('vrModalDownloadLink');
                        if (dl) {
                            if (d.video) {
                                dl.href = d.video;
                                dl.classList.remove('d-none');
                            } else {
                                dl.classList.add('d-none');
                            }
                        }

                        const mediaWrap = document.getElementById('vrModalMediaWrap');
                        const mediaGrid = document.getElementById('vrModalMedia');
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
                            img.style.width = '72px';
                            img.style.height = '72px';
                            a.appendChild(img);
                            mediaGrid.appendChild(a);
                        });
                        mediaWrap.classList.toggle('d-none', mediaList.length === 0);
                    });

                    videoModal.addEventListener('hidden.bs.modal', function() {
                        videoEl.pause();
                        videoEl.removeAttribute('src');
                        videoEl.load();
                        const prodImg = document.getElementById('vrModalProductImg');
                        if (prodImg) prodImg.removeAttribute('src');
                    });
                }

                // Customer popup modal.
                const customerModal = document.getElementById('customerModal');
                if (customerModal) {
                    customerModal.addEventListener('show.bs.modal', function(event) {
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
    @endpush
@endsection
