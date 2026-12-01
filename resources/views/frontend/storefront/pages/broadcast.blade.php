@extends('layouts.main')
@section('title', 'Broadcast — NutriBuddy')

@push('styles')
    <link rel="stylesheet"
        href="{{ asset('assets/css/broadcast.css') }}?v={{ filemtime(public_path('assets/css/broadcast.css')) }}">
@endpush

@push('scripts')
    <script defer
        src="{{ asset('assets/js/pages/broadcast.js') }}?v={{ filemtime(public_path('assets/js/pages/broadcast.js')) }}"></script>
@endpush

@section('content')
    <section class="product-listing-hero">
        <div class="product-listing-hero-inner">
            <nav class="product-listing-breadcrumb" aria-label="Breadcrumb">
                <a href="{{ route('home') }}">Home</a>
                <span aria-hidden="true">/</span>
                <span aria-current="page">Broadcast</span>
            </nav>
            <span class="product-listing-hero-badge">NutriBuddy · Broadcast</span>
            <h1 class="product-listing-hero-title">Broadcast</h1>
            <p class="product-listing-hero-sub">Watch our videos and broadcasts.</p>
        </div>
    </section>

    <section class="broadcast-page" aria-label="NutriBuddy broadcasts">
        <div class="broadcast-video-grid">
            <section class="broadcast-video-card" aria-label="Broadcast video 1">
                <iframe
                    src="https://www.youtube.com/embed/H326D6aLYTQ"
                    title="NutriBuddy broadcast video 1"
                    loading="lazy"
                    referrerpolicy="strict-origin-when-cross-origin"
                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                    allowfullscreen></iframe>
            </section>
            <section class="broadcast-video-card" aria-label="Broadcast video 2">
                <iframe
                    src="https://www.youtube.com/embed/2N7gqene98I"
                    title="NutriBuddy broadcast video 2"
                    loading="lazy"
                    referrerpolicy="strict-origin-when-cross-origin"
                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                    allowfullscreen></iframe>
            </section>
        </div>
        <div id="broadcast-extra-videos" class="broadcast-video-grid" hidden>
            <section class="broadcast-video-card" aria-label="Broadcast video 3">
                <iframe
                    src="https://www.youtube.com/embed/H326D6aLYTQ"
                    title="NutriBuddy broadcast video 3"
                    loading="lazy"
                    referrerpolicy="strict-origin-when-cross-origin"
                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                    allowfullscreen></iframe>
            </section>
            <section class="broadcast-video-card" aria-label="Broadcast video 4">
                <iframe
                    src="https://www.youtube.com/embed/2N7gqene98I"
                    title="NutriBuddy broadcast video 4"
                    loading="lazy"
                    referrerpolicy="strict-origin-when-cross-origin"
                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                    allowfullscreen></iframe>
            </section>
        </div>
        <button
            class="broadcast-toggle"
            type="button"
            aria-controls="broadcast-extra-videos"
            aria-expanded="false"
            data-broadcast-toggle>View More</button>
    </section>
@endsection
