@php
    $reviewState = $reviewState ?? 'guest';
@endphp

<section id="leave-review" class="pdp-review-box-wrap">
    <style>
        .pdp-review-box-wrap { padding: 32px 5% 48px; }
        .pdp-review-box { max-width: 860px; margin: 0 auto; background: #fff; border: 1px solid #f3dce8; border-radius: 20px; padding: 28px; box-shadow: 0 8px 30px rgba(0, 0, 0, .05); }
        .pdp-review-box h3 { font-size: 1.3rem; font-weight: 800; margin: 0 0 6px; }
        .pdp-review-box p.sub { color: #6b7280; font-size: .92rem; margin: 0 0 18px; }
        .pdp-review-stars { display: flex; gap: 6px; margin-bottom: 14px; }
        .pdp-review-stars span { font-size: 2rem; cursor: pointer; color: #d1d5db; line-height: 1; }
        .pdp-review-stars span.on { color: #fbbf24; }
        .pdp-review-box textarea { width: 100%; border: 1px solid #e5e7eb; border-radius: 14px; padding: 12px 14px; font-size: .95rem; resize: vertical; }
        .pdp-review-files { display: flex; gap: 12px; flex-wrap: wrap; margin: 14px 0; }
        .pdp-review-files label { border: 1px dashed #c4b5fd; border-radius: 12px; padding: 10px 16px; font-weight: 700; font-size: .85rem; cursor: pointer; }
        .pdp-review-files input { display: none; }
        .pdp-review-chosen { font-size: .8rem; color: #6b7280; margin-bottom: 12px; }
        .pdp-review-submit { background: linear-gradient(90deg, #ec4899, #7c3aed); color: #fff; border: 0; border-radius: 14px; padding: 12px 28px; font-weight: 800; cursor: pointer; }
        .pdp-review-note { background: #fff7ed; border-radius: 12px; padding: 14px 16px; font-size: .92rem; }
        .pdp-review-errors { background: #fef2f2; color: #b91c1c; border-radius: 12px; padding: 10px 16px; margin-bottom: 14px; font-size: .88rem; }
    </style>

    <div class="pdp-review-box">
        <h3>{{ __('product.reviews.leave_title') }}</h3>

        @if ($errors->any())
            <div class="pdp-review-errors">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        @if ($reviewState === 'guest')
            <p class="sub">{{ __('product.reviews.login_prompt') }}</p>
            <a class="pdp-review-submit" style="text-decoration:none;display:inline-block;" href="{{ route('frontend.login') }}">{{ __('product.reviews.login_cta') }}</a>
        @elseif ($reviewState === 'not_purchased')
            <div class="pdp-review-note">{{ __('product.reviews.not_purchased') }}</div>
        @elseif ($reviewState === 'already_reviewed')
            <div class="pdp-review-note">
                {{ __('product.reviews.already_reviewed') }}
                @if ($userReview && ! $userReview->is_active)
                    {{ __('product.reviews.awaiting_approval') }}
                @endif
            </div>
        @else
            <p class="sub">{{ __('product.reviews.leave_subtitle') }}</p>
            <form action="{{ route('reviews.store', $product->id) }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="pdp-review-stars" id="pdpReviewStars" aria-label="Your rating">
                    @for ($i = 1; $i <= 5; $i++)
                        <span data-val="{{ $i }}" class="{{ $i <= (int) old('rating', 5) ? 'on' : '' }}">★</span>
                    @endfor
                </div>
                <input type="hidden" name="rating" id="pdpReviewRating" value="{{ (int) old('rating', 5) }}">

                <textarea name="comment" rows="4" maxlength="1000" placeholder="{{ __('product.reviews.comment_placeholder') }}" required>{{ old('comment') }}</textarea>

                <div class="pdp-review-files">
                    <label>{{ __('product.reviews.add_photos') }} <input type="file" name="review_images[]" multiple accept="image/*" id="pdpReviewImages"></label>
                    <label>{{ __('product.reviews.add_video') }} <input type="file" name="review_video" accept="video/*" id="pdpReviewVideo"></label>
                </div>
                <div class="pdp-review-chosen" id="pdpReviewChosen"></div>

                <button type="submit" class="pdp-review-submit">{{ __('product.reviews.post_review') }}</button>
            </form>

            <script>
                (function () {
                    var stars = document.querySelectorAll('#pdpReviewStars span');
                    var input = document.getElementById('pdpReviewRating');
                    var photosLabel = @json(__('product.reviews.selected_photos', ['count' => ':count']));
                    var videoLabel = @json(__('product.reviews.selected_video'));
                    var selectedTemplate = @json(__('product.reviews.selected_prefix', ['summary' => ':summary']));
                    stars.forEach(function (star) {
                        star.addEventListener('click', function () {
                            var val = parseInt(star.dataset.val, 10);
                            input.value = val;
                            stars.forEach(function (s) { s.classList.toggle('on', parseInt(s.dataset.val, 10) <= val); });
                        });
                    });
                    var chosen = document.getElementById('pdpReviewChosen');
                    function showChosen() {
                        var parts = [];
                        var imgs = document.getElementById('pdpReviewImages').files.length;
                        var vid = document.getElementById('pdpReviewVideo').files.length;
                        if (imgs) parts.push(photosLabel.replace(':count', String(imgs)));
                        if (vid) parts.push(videoLabel);
                        chosen.textContent = parts.length ? selectedTemplate.replace(':summary', parts.join(', ')) : '';
                    }
                    document.getElementById('pdpReviewImages').addEventListener('change', showChosen);
                    document.getElementById('pdpReviewVideo').addEventListener('change', showChosen);
                })();
            </script>
        @endif
    </div>
</section>