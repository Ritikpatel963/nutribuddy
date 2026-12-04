@extends('layouts.user-panel')
@section('title', 'Supplements')
@section('panel-page-class', 'panel-supplements')
@section('panel-content')
<div class="nbPage">
  <div class="nbPageHead"><h1 class="nbPageTitle">Supplement Schedule</h1><p class="nbPageMeta">{{ $child?->name ?? 'Your child' }} · Products selected for this diet plan</p></div>
  <div class="nbCardGrid">
    @forelse($products as $product)
      @php
        $productLower = strtolower((string) ($product->name . ' ' . $product->slug));
        $fallbackRel = str_contains($productLower, 'kadha')
          ? 'img/newwkadha.png'
          : (str_contains($productLower, 'brain')
            ? 'img/productt-red.png'
            : (str_contains($productLower, 'immunit') || str_contains($productLower, 'multivitamin')
              ? 'img/productt.png'
              : 'img/product2.png'));
        $fallbackUrl = asset($fallbackRel);
        $imgUrl = $product->defaultCardImageUrl($fallbackRel) ?? $fallbackUrl;
        $cleanDescription = \Illuminate\Support\Str::limit(
          trim(preg_replace('/\s+/', ' ', strip_tags((string) ($product->short_description ?: $product->description))) ?? ''),
          145
        );
        $flavour = $product->recommended_flavour ?? null;
        $dosage  = $product->recommended_dosage ?? $product->dosage;
        $routine = $product->recommended_routine ?? $product->routine;
        $note    = $product->recommended_note ?? null;
      @endphp
      <article class="nbCard">
        <div class="nbCardMedia">
          <img src="{{ $imgUrl }}"
               alt="{{ $product->name }}"
               loading="lazy"
               onerror="this.onerror=null;this.src='{{ $fallbackUrl }}';">
        </div>
        <div class="nbCardName">{{ $product->name }}</div>
        <div class="nbCardWhen">{{ $routine ?: 'Use as directed by your nutritionist' }}</div>
        <div class="nbCardDivider"></div>
        <p class="nbCardDesc">{{ $cleanDescription }}</p>
        @if($note)
          <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:10px 12px;margin-bottom:12px;font-size:.82rem;color:#166534;font-weight:600;">
            Nutrition Note: {{ $note }}
          </div>
        @endif
        @if($flavour || $dosage)
          <div class="nbStatRow">
            @if($flavour)
              <div class="nbStatBox">
                <div class="nbStatVal">{{ $flavour }}</div>
                <div class="nbStatLabel">Flavour</div>
              </div>
            @endif
            @if($dosage)
              <div class="nbStatBox">
                <div class="nbStatVal">{{ $dosage }}</div>
                <div class="nbStatLabel">Dosage</div>
              </div>
            @endif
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
