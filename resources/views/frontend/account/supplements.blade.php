@extends('layouts.user-panel')
@section('title', 'Supplements')
@section('panel-page-class', 'panel-supplements')
@section('panel-content')
<div class="nbPage">
  <div class="nbPageHead"><h1 class="nbPageTitle">Supplement Schedule</h1><p class="nbPageMeta">{{ $child?->name ?? 'Your child' }} · Products selected for this diet plan</p></div>
  <div class="nbCardGrid">
    @forelse($products as $product)
      @php
        $rawImagePath = $product->card_image_path
          ?: $product->primaryImage?->image_path
          ?: $product->images->first()?->image_path;
        $productLower = strtolower((string) ($product->name . ' ' . $product->slug));
        $fallbackRel = str_contains($productLower, 'kadha')
          ? 'img/newwkadha.png'
          : (str_contains($productLower, 'brain')
            ? 'img/productt-red.png'
            : (str_contains($productLower, 'immunit') || str_contains($productLower, 'multivitamin')
              ? 'img/productt.png'
              : 'img/product2.png'));
        $fallbackUrl = asset($fallbackRel);
        if (is_string($rawImagePath) && $rawImagePath !== '') {
          if (\Illuminate\Support\Str::startsWith($rawImagePath, ['http://', 'https://'])) {
            $imgUrl = $rawImagePath;
          } elseif (file_exists(public_path(ltrim($rawImagePath, '/')))) {
            $imgUrl = asset(ltrim($rawImagePath, '/'));
          } elseif (\Illuminate\Support\Facades\Storage::disk('public')->exists($rawImagePath)) {
            $imgUrl = asset('storage/' . ltrim($rawImagePath, '/'));
          } else {
            $imgUrl = $fallbackUrl;
          }
        } else {
          $imgUrl = $fallbackUrl;
        }
        $cleanDescription = \Illuminate\Support\Str::limit(
          trim(preg_replace('/\s+/', ' ', strip_tags((string) ($product->short_description ?: $product->description))) ?? ''),
          145
        );
      @endphp
      <article class="nbCard">
        <div class="nbCardMedia">
          <img src="{{ $imgUrl }}"
               alt="{{ $product->name }}"
               loading="lazy"
               onerror="this.onerror=null;this.src='{{ $fallbackUrl }}';">
        </div>
        <div class="nbCardName">{{ $product->name }}</div>
        <div class="nbCardWhen">{{ $product->routine ?: 'Use as directed by your nutritionist' }}</div>
        <div class="nbCardDivider"></div>
        <p class="nbCardDesc">{{ $cleanDescription }}</p>
        @if($product->dosage)
          <div class="nbStatRow">
            <div class="nbStatBox">
              <div class="nbStatVal">{{ $product->dosage }}</div>
              <div class="nbStatLabel">Dosage</div>
            </div>
          </div>
        @endif
        <a class="nbReorderBtn" href="{{ route('product.show', $product->slug) }}">View product <span class="nbReorderArrow">→</span></a>
      </article>
    @empty
      <div class="nbAlertBox"><div class="nbAlertHead">No supplements selected</div><div class="nbAlertBody">Your nutritionist can add products while reviewing your diet chart.</div></div>
    @endforelse
  </div>
</div>
@endsection
