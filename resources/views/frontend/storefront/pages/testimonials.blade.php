@extends('layouts.main')

@section('title', 'Testimonials - NutriBuddy')
@section('meta_description', 'Read verified reviews and video stories from thousands of Indian parents using NutriBuddy gummies and personalized diet plans for their children.')
@section('meta_keywords', 'NutriBuddy reviews, parent testimonials, kids gummies feedback, NutriBuddy results')

@section('content')
    @php
        $gradients = [
            'linear-gradient(160deg,#FF8FAB,#FF4D8F)',
            'linear-gradient(160deg,#7BC8FF,#0099DD)',
            'linear-gradient(160deg,#B79FFF,#7C3AED)',
            'linear-gradient(160deg,#6EF0C0,#00A87A)',
        ];

        $totalReviews = (int) ($summary['totalReviews'] ?? 0);
        $displayAvg = (string) ($summary['displayAvg'] ?? '0.0');
        $ratingDistribution = $summary['ratingDistribution'] ?? [];
        $verifiedMap = array_flip($verifiedUserIds ?? []);
    @endphp

    <section class="testimonials-hero">
        <div class="testimonials-hero-inner">
            <div>
                <div class="testimonials-crumb">
                    <a href="{{ route('home') }}">Home</a>
                    <span>/</span>
                    <span>Testimonials</span>
                </div>
                <span class="testimonials-badge">Parent Reviews</span>
                <h1 class="testimonials-title">Real stories from <span>NutriBuddy</span> families</h1>
                <p class="testimonials-sub">Parents use NutriBuddy for daily wellness routines, picky eating support, focus, immunity, and calmer family habits. Here is what they are saying.</p>
                <div class="testimonials-actions">
                    <a class="testimonials-btn" href="{{ route('product') }}">Shop Products</a>
                    <a class="testimonials-link" href="{{ route('diet_chart') }}">Get Diet Chart</a>
                </div>
            </div>

            <div class="testimonials-score-card">
                @if($totalReviews > 0)
                    <div class="score-top">
                        <div class="score-number">{{ $displayAvg }}</div>
                        <div class="score-copy">
                            <strong>Parent rated</strong>
                            <span>Based on {{ number_format($totalReviews) }} verified reviews</span>
                            <div class="score-stars">
                                @for($i = 0; $i < 5; $i++)
                                    {{ $i < round((float) $displayAvg) ? '★' : '☆' }}
                                @endfor
                            </div>
                        </div>
                    </div>
                    <div class="score-bars">
                        @foreach($ratingDistribution as $dist)
                            <div class="score-row">
                                <span>{{ $dist['star'] }} ★</span>
                                <div class="score-track"><div class="score-fill" style="width:{{ $dist['percent'] }}%"></div></div>
                                <span>{{ $dist['percent'] }}%</span>
                            </div>
                        @endforeach
                    </div>
                @else
                    <div class="score-top" style="display:flex; justify-content:center; align-items:center; min-height: 120px;">
                        <div class="score-copy" style="text-align:center;">
                            <strong>No customer reviews yet.</strong>
                            <span>Check back later as our families share their stories!</span>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </section>

    <section class="testimonials-page">
        <div class="testimonials-wrap">
            <div id="textReviewsSection">
                <div class="testimonials-section-head">
                    <div>
                        <span class="section-kicker">Family results</span>
                        <h2 class="section-title">Wellness routines parents can actually keep</h2>
                        <p class="section-sub">Clean, scannable stories from families using NutriBuddy as part of their child's everyday nutrition and wellness routine.</p>
                    </div>
                    <div style="display:flex; flex-direction:column; gap:14px;">
                        <div class="trust-pills">
                            <span class="testimonials-trust-pill">Verified parents</span>
                            <span class="testimonials-trust-pill">Kid-approved taste</span>
                            <span class="testimonials-trust-pill">Daily routine friendly</span>
                        </div>
                        <div class="testimonials-filter-row">
                            <form method="GET" action="{{ route('testimonials') }}#textReviewsSection" style="display:inline-flex; align-items:center;">
                                <input type="hidden" name="sort" value="{{ $sort }}">
                                <select name="product_id" class="testimonials-product-select" aria-label="Filter reviews by product" onchange="this.form.submit()">
                                    <option value="">All Products</option>
                                    @foreach($products as $filterProduct)
                                        <option value="{{ $filterProduct->id }}" @selected($productId === $filterProduct->id)>{{ $filterProduct->name }}</option>
                                    @endforeach
                                </select>
                            </form>

                            <div class="sort-pills" style="display:flex; gap:8px; overflow-x:auto; padding-bottom:2px; scrollbar-width:none;">
                                @foreach(['latest' => 'Latest', 'positive' => 'Positive', 'negative' => 'Negative'] as $sortKey => $sortLabel)
                                    @php
                                        $sortUrl = route('testimonials', array_filter([
                                            'sort' => $sortKey,
                                            'product_id' => $productId,
                                        ])).'#textReviewsSection';
                                    @endphp
                                    <a href="{{ $sortUrl }}"
                                       data-testimonials-ajax-link
                                       class="testimonials-trust-pill"
                                       style="text-decoration:none; {{ $sort === $sortKey ? 'background:var(--pk); color:#fff; border-color:var(--pk);' : '' }}">{{ $sortLabel }}</a>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                @if($featuredReview && $textReviews->currentPage() === 1)
                    @php
                        $featuredVerified = $featuredReview->user_id && isset($verifiedMap[(int) $featuredReview->user_id]);
                    @endphp
                    <div class="featured-story">
                        <div class="featured-media" style="position: relative; overflow: hidden;">
                            @if($featuredHasMedia && $featuredReview->image_path)
                                <img src="{{ route('storage.public', ['path' => ltrim((string) $featuredReview->image_path, '/')]) }}"
                                     alt="Featured Parent Review"
                                     loading="lazy"
                                     style="position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; z-index: 0;">
                                <div style="position: absolute; inset: 0; background: linear-gradient(to top, rgba(0,0,0,0.7) 0%, transparent 60%); z-index: 1;"></div>
                            @else
                                <div class="featured-avatar" style="position: relative; z-index: 2;">💬</div>
                            @endif
                            <div class="featured-product" style="position: relative; z-index: 2; margin-top: auto;">Featured Story · {{ $featuredReview->product?->name ?? 'NutriBuddy' }}</div>
                        </div>

                        <div class="featured-content">
                            <div class="featured-stars">
                                @for($i = 0; $i < 5; $i++) {{ $i < $featuredReview->rating ? '★' : '☆' }} @endfor
                            </div>
                            <div class="featured-quote">"{{ Str::limit($featuredReview->comment, 60) }}"</div>
                            <p class="featured-text">{{ $featuredReview->comment }}</p>
                            @include('partials.review-admin-reply', ['review' => $featuredReview])
                            <div class="featured-author">
                                <div class="author-mark">{{ strtoupper(mb_substr((string) ($featuredReview->user?->name ?? 'P'), 0, 2)) }}</div>
                                <div>
                                    <div class="author-name">{{ $featuredReview->user?->name ?? 'Anonymous Parent' }}</div>
                                    <div class="author-meta">{{ $featuredVerified ? 'Verified Purchase' : 'Verified Parent' }}</div>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif

                <div class="reviews-grid" id="textReviewsGrid">
                    @forelse($textReviews as $index => $review)
                        @php
                            $bgColor = ['#FFE8F5', '#E8F5FF', '#EDE9FE', '#FFF4D6', '#E7FFF5', '#FFEAF0'][$index % 6];
                            $isVerifiedPurchase = $review->user_id && isset($verifiedMap[(int) $review->user_id]);
                            $cardImages = !empty($review->images)
                                ? $review->images
                                : ($review->image_path ? [$review->image_path] : []);
                            $resolvedLightboxUrls = array_map(
                                fn ($img) => route('storage.public', ['path' => ltrim((string) $img, '/')]),
                                $cardImages
                            );
                        @endphp
                        <article class="review-card">
                            <div class="review-stars">
                                @for($i = 0; $i < 5; $i++) {{ $i < $review->rating ? '★' : '☆' }} @endfor
                            </div>
                            <span class="review-tag">{{ $review->product?->name ?? 'Parent Review' }}</span>
                            @if(count($resolvedLightboxUrls) > 0)
                                <div style="margin: 15px 0; display: flex; gap: 8px;">
                                    @foreach(array_slice($resolvedLightboxUrls, 0, 3) as $idx => $imgUrl)
                                        <div style="width: 70px; height: 70px; border-radius: 8px; overflow: hidden; position: relative; cursor: pointer;"
                                             onclick="openLightbox('{{ e(json_encode($resolvedLightboxUrls)) }}', {{ $idx }})">
                                            <img src="{{ $imgUrl }}" alt="Customer review photo" loading="lazy" style="width: 100%; height: 100%; object-fit: cover;">
                                            @if($idx === 2 && count($resolvedLightboxUrls) > 3)
                                                <div style="position: absolute; inset: 0; background: rgba(0,0,0,0.5); color: white; display: flex; align-items: center; justify-content: center; font-weight: bold;">
                                                    +{{ count($resolvedLightboxUrls) - 3 }}
                                                </div>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                            <p class="review-text">"{{ $review->comment }}"</p>
                            @include('partials.review-admin-reply', ['review' => $review])
                            <div class="review-author">
                                <div class="review-avatar" style="background: {{ $bgColor }}; color: var(--dk);">
                                    {{ strtoupper(mb_substr((string) ($review->user?->name ?? 'P'), 0, 2)) }}
                                </div>
                                <div>
                                    <div class="review-name">{{ $review->user?->name ?? 'Anonymous Parent' }}</div>
                                    <div class="review-meta">{{ $isVerifiedPurchase ? 'Verified Purchase' : 'Verified Parent' }}</div>
                                </div>
                            </div>
                        </article>
                    @empty
                        @if(!$featuredReview)
                            <div style="grid-column: 1 / -1; text-align: center; padding: 48px 20px; background: #fff; border-radius: 20px; border: 1px dashed #e2d5ea;">
                                <strong style="display:block; color:var(--dk); margin-bottom:6px;">No reviews found for this selection.</strong>
                                <span style="color:#6b6472; font-size:.92rem;">Try switching the filter to All Products.</span>
                            </div>
                        @endif
                    @endforelse
                </div>

                @if($textReviews->hasPages())
                    @php
                        $currentPage = $textReviews->currentPage();
                        $lastPage = $textReviews->lastPage();
                        $windowStart = max(1, $currentPage - 2);
                        $windowEnd = min($lastPage, $currentPage + 2);
                    @endphp
                    <div class="nb-pagination-wrap">
                        <div class="nb-pagination-meta">
                            Showing {{ number_format($textReviews->firstItem()) }}–{{ number_format($textReviews->lastItem()) }} of {{ number_format($textReviews->total()) }} reviews
                        </div>
                        <div role="navigation" class="nb-pagination" id="textReviewsPagination" aria-label="Testimonials pagination">
                            <a href="{{ $textReviews->previousPageUrl() ?: '#' }}"
                               data-testimonials-ajax-link
                               class="nb-page-link {{ $textReviews->onFirstPage() ? 'is-disabled' : '' }}"
                               @if($textReviews->onFirstPage()) aria-disabled="true" tabindex="-1" @endif>← Prev</a>

                            @if($windowStart > 1)
                                <a href="{{ $textReviews->url(1) }}" data-testimonials-ajax-link class="nb-page-link">1</a>
                                @if($windowStart > 2)
                                    <span class="nb-page-ellipsis" aria-hidden="true">…</span>
                                @endif
                            @endif

                            @foreach($textReviews->getUrlRange($windowStart, $windowEnd) as $pageNumber => $pageUrl)
                                <a href="{{ $pageUrl }}"
                                   data-testimonials-ajax-link
                                   class="nb-page-link {{ $pageNumber === $currentPage ? 'is-active' : '' }}"
                                   @if($pageNumber === $currentPage) aria-current="page" @endif>{{ $pageNumber }}</a>
                            @endforeach

                            @if($windowEnd < $lastPage)
                                @if($windowEnd < $lastPage - 1)
                                    <span class="nb-page-ellipsis" aria-hidden="true">…</span>
                                @endif
                                <a href="{{ $textReviews->url($lastPage) }}" data-testimonials-ajax-link class="nb-page-link">{{ $lastPage }}</a>
                            @endif

                            <a href="{{ $textReviews->nextPageUrl() ?: '#' }}"
                               data-testimonials-ajax-link
                               class="nb-page-link {{ $textReviews->hasMorePages() ? '' : 'is-disabled' }}"
                               @if(!$textReviews->hasMorePages()) aria-disabled="true" tabindex="-1" @endif>Next →</a>
                        </div>
                    </div>
                @endif
            </div>

            <div class="video-review-section" id="videoReviewsSection">
                <div class="testimonials-section-head">
                    <div>
                        <span class="section-kicker">Video reviews</span>
                        <h2 class="section-title">Short stories from real routines</h2>
                        <p class="section-sub">Real clips from families using NutriBuddy at home every day.</p>
                    </div>
                </div>

                @if($videoReviews->isNotEmpty())
                    <div class="video-strip" id="videoReviewsGrid">
                        @foreach($videoReviews as $index => $video)
                            @php $bg = $gradients[$index % count($gradients)]; @endphp
                            <article class="video-card" style="background: {{ $bg }}; position: relative; overflow: hidden; cursor: pointer;" onclick="toggleTestimonialVideo(this, event)">
                                <video loop playsinline preload="metadata" style="position: absolute; top:0; left:0; width:100%; height:100%; object-fit:cover; opacity: 0.6; transition: opacity 0.3s;">
                                    @if($video->video_path)
                                        <source src="{{ route('storage.public', ['path' => ltrim((string) $video->video_path, '/')]) }}" type="video/mp4">
                                    @endif
                                </video>
                                <div style="display: flex; justify-content: space-between; position: relative; z-index: 2; align-items: center;">
                                    <div class="video-mute-toggle" style="background: rgba(255,255,255,0.22); border-radius: 50%; width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; backdrop-filter: blur(8px); cursor: pointer;" onclick="toggleMute(this, event)">🔇</div>
                                    <div class="video-play">▶</div>
                                </div>
                                <div class="video-info" style="position: relative; z-index: 2; pointer-events: none;">
                                    <div class="video-stars">
                                        @for($i = 0; $i < 5; $i++) {{ $i < $video->rating ? '★' : '☆' }} @endfor
                                    </div>
                                    <div class="video-name">{{ $video->user?->name ?? 'Anonymous Parent' }}</div>
                                    <div class="video-copy">{{ Str::limit($video->comment, 50) }}</div>
                                </div>
                            </article>
                        @endforeach
                    </div>

                    @if($videoReviews->hasPages())
                        <div class="nb-pagination-wrap">
                            <div role="navigation" class="nb-pagination" id="videoReviewsPagination" aria-label="Video reviews pagination">
                                <a href="{{ $videoReviews->previousPageUrl() ?: '#' }}"
                                   class="nb-page-link {{ $videoReviews->onFirstPage() ? 'is-disabled' : '' }}"
                                   @if($videoReviews->onFirstPage()) aria-disabled="true" tabindex="-1" @endif>← Prev</a>
                                <span class="nb-pagination-meta">Page {{ $videoReviews->currentPage() }} of {{ $videoReviews->lastPage() }}</span>
                                <a href="{{ $videoReviews->nextPageUrl() ?: '#' }}"
                                   class="nb-page-link {{ $videoReviews->hasMorePages() ? '' : 'is-disabled' }}"
                                   @if(!$videoReviews->hasMorePages()) aria-disabled="true" tabindex="-1" @endif>Next →</a>
                            </div>
                        </div>
                    @endif
                @else
                    <p style="color:#6b6472; margin:0;">No video stories uploaded yet.</p>
                @endif
            </div>

            <div class="testimonial-cta">
                <div>
                    <h2>Ready to build your child's daily wellness routine?</h2>
                    <p>Explore gummies by goal, compare formulas, or start with a personalized diet chart to understand what your child needs most.</p>
                </div>
                <a class="testimonials-btn" href="{{ route('product') }}">Explore Products</a>
            </div>
        </div>
    </section>

    <!-- Lightbox Modal -->
    <div id="imageLightbox" style="display: none; position: fixed; inset: 0; z-index: 9999; background: rgba(0,0,0,0.9); align-items: center; justify-content: center; flex-direction: column;">
        <button type="button" onclick="closeLightbox()" style="position: absolute; top: 20px; right: 30px; background: none; border: none; color: white; font-size: 30px; cursor: pointer;">✕</button>

        <div style="position: relative; max-width: 90%; max-height: 80vh; display: flex; align-items: center;">
            <button type="button" id="lbPrev" style="position: absolute; left: -50px; background: none; border: none; color: white; font-size: 40px; cursor: pointer;">‹</button>
            <img id="lbMainImg" alt="Review full image" style="max-width: 100%; max-height: 80vh; object-fit: contain; border-radius: 8px;">
            <button type="button" id="lbNext" style="position: absolute; right: -50px; background: none; border: none; color: white; font-size: 40px; cursor: pointer;">›</button>
        </div>

        <div id="lbThumbnails" style="display: flex; gap: 10px; margin-top: 20px; max-width: 90%; overflow-x: auto; padding-bottom: 10px;"></div>
    </div>

    <script>
        function toggleTestimonialVideo(card, e) {
            const video = card.querySelector('video');
            const playBtn = card.querySelector('.video-play');
            const muteBtn = card.querySelector('.video-mute-toggle');
            if (!video) return;

            if (video.paused) {
                document.querySelectorAll('.video-card video').forEach(v => {
                    v.pause();
                    v.muted = true;
                    v.style.opacity = '0.6';
                    const cardEl = v.closest('.video-card');
                    if (cardEl) {
                        const pb = cardEl.querySelector('.video-play');
                        const mb = cardEl.querySelector('.video-mute-toggle');
                        if (pb) pb.innerText = '▶';
                        if (mb) mb.innerText = '🔇';
                    }
                });

                video.muted = false;
                if (muteBtn) muteBtn.innerText = '🔊';
                video.play();
                if (playBtn) playBtn.innerText = 'II';
                video.style.opacity = '1';
            } else {
                video.pause();
                video.muted = true;
                if (muteBtn) muteBtn.innerText = '🔇';
                if (playBtn) playBtn.innerText = '▶';
                video.style.opacity = '0.6';
            }
        }

        function toggleMute(btn, e) {
            e.stopPropagation();
            const card = btn.closest('.video-card');
            const video = card?.querySelector('video');
            if (!video) return;

            video.muted = !video.muted;
            btn.innerText = video.muted ? '🔇' : '🔊';
        }

        (function setupTestimonialsPagination() {
            const container = document.getElementById('textReviewsSection');
            if (!container || !window.fetch || !window.history) return;

            container.addEventListener('click', function (event) {
                const link = event.target.closest('a[data-testimonials-ajax-link]');
                if (!link || link.classList.contains('is-disabled') || link.getAttribute('href') === '#') {
                    return;
                }

                event.preventDefault();
                const targetUrl = link.href;
                container.style.opacity = '0.65';

                fetch(targetUrl, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                    .then(res => {
                        if (!res.ok) throw new Error('Network error');
                        return res.text();
                    })
                    .then(html => {
                        const doc = new DOMParser().parseFromString(html, 'text/html');
                        const nextSection = doc.getElementById('textReviewsSection');
                        if (!nextSection) {
                            window.location.href = targetUrl;
                            return;
                        }
                        container.innerHTML = nextSection.innerHTML;
                        container.style.opacity = '1';
                        window.history.pushState({}, '', targetUrl);
                        container.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    })
                    .catch(() => {
                        window.location.href = targetUrl;
                    });
            });
        })();

        let currentLightboxImages = [];
        let currentLightboxIndex = 0;

        function openLightbox(imagesJson, startIndex = 0) {
            try {
                currentLightboxImages = JSON.parse(imagesJson);
                if (!Array.isArray(currentLightboxImages) || currentLightboxImages.length === 0) return;

                currentLightboxIndex = startIndex;
                document.getElementById('imageLightbox').style.display = 'flex';
                updateLightbox();
            } catch (e) {}
        }

        function closeLightbox() {
            document.getElementById('imageLightbox').style.display = 'none';
        }

        function updateLightbox() {
            const mainImg = document.getElementById('lbMainImg');
            const thumbsContainer = document.getElementById('lbThumbnails');

            mainImg.src = currentLightboxImages[currentLightboxIndex];

            thumbsContainer.innerHTML = '';
            currentLightboxImages.forEach((imgUrl, idx) => {
                const thumb = document.createElement('img');
                thumb.src = imgUrl;
                thumb.style.height = '60px';
                thumb.style.width = '60px';
                thumb.style.objectFit = 'cover';
                thumb.style.borderRadius = '6px';
                thumb.style.cursor = 'pointer';
                thumb.style.opacity = idx === currentLightboxIndex ? '1' : '0.5';
                thumb.style.border = idx === currentLightboxIndex ? '2px solid white' : 'none';
                thumb.onclick = () => {
                    currentLightboxIndex = idx;
                    updateLightbox();
                };
                thumbsContainer.appendChild(thumb);
            });

            document.getElementById('lbPrev').style.display = currentLightboxImages.length > 1 ? 'block' : 'none';
            document.getElementById('lbNext').style.display = currentLightboxImages.length > 1 ? 'block' : 'none';
        }

        document.getElementById('lbPrev').onclick = () => {
            currentLightboxIndex = (currentLightboxIndex - 1 + currentLightboxImages.length) % currentLightboxImages.length;
            updateLightbox();
        };

        document.getElementById('lbNext').onclick = () => {
            currentLightboxIndex = (currentLightboxIndex + 1) % currentLightboxImages.length;
            updateLightbox();
        };
    </script>
@endsection
