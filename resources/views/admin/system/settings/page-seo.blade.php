@extends('layouts.admin')
@php
    $title = 'Page SEO';
    $subTitle = 'Manage search and social metadata for public pages';
    $page = $pages[$selectedPage];
    $field = fn (string $name, string $default = '') => old($name, $pageSettings[$name] ?? $default);
@endphp

@section('content')
    <div class="row g-4">
        <div class="col-12">
            <div class="card border-0 radius-12">
                <div class="card-body p-20">
                    <div class="row align-items-end g-3">
                        <div class="col-md-8">
                            <label for="seoPageSelector" class="form-label fw-semibold">Choose a page</label>
                            <select id="seoPageSelector" class="form-select">
                                @foreach ($pages as $routeName => $pageOption)
                                    <option value="{{ $routeName }}" @selected($selectedPage === $routeName)>
                                        {{ $pageOption['label'] }} — {{ $pageOption['path'] }}
                                    </option>
                                @endforeach
                            </select>
                            <small class="text-secondary-light d-block mt-2">Blog posts and product pages keep their existing SEO editors.</small>
                        </div>
                        <div class="col-md-4 text-md-end">
                            <a href="{{ url($page['path']) }}" target="_blank" rel="noopener" class="btn btn-outline-primary-600">
                                Preview {{ $page['label'] }} <iconify-icon icon="solar:arrow-right-up-linear" class="ms-1"></iconify-icon>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-8">
            <div class="card border-0 radius-12">
                <div class="card-header bg-base border-bottom py-16 px-20">
                    <h6 class="card-title mb-0 fw-bold">{{ $page['label'] }} metadata</h6>
                    <small class="text-secondary-light">Page URL: {{ $page['path'] }}</small>
                </div>
                <div class="card-body p-20">
                    <form action="{{ route('admin.ecommerce.settings.page-seo.update') }}" method="POST">
                        @csrf
                        <input type="hidden" name="page" value="{{ $selectedPage }}">
                        <div class="row g-3">
                            <div class="col-12">
                                <label for="seoTitle" class="form-label fw-semibold">SEO title</label>
                                <input id="seoTitle" type="text" name="title" maxlength="255" class="form-control @error('title') is-invalid @enderror"
                                    value="{{ $field('title') }}" placeholder="A clear title for search results">
                                @error('title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12">
                                <label for="seoDescription" class="form-label fw-semibold">Meta description</label>
                                <textarea id="seoDescription" name="description" rows="3" maxlength="1000" class="form-control @error('description') is-invalid @enderror"
                                    placeholder="Describe this page for search results">{{ $field('description') }}</textarea>
                                @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12">
                                <label for="seoKeywords" class="form-label fw-semibold">Meta keywords</label>
                                <input id="seoKeywords" type="text" name="keywords" maxlength="1000" class="form-control @error('keywords') is-invalid @enderror"
                                    value="{{ $field('keywords') }}" placeholder="Comma-separated keywords">
                                @error('keywords') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6">
                                <label for="seoRobots" class="form-label fw-semibold">Search engine indexing</label>
                                <select id="seoRobots" name="robots" class="form-select @error('robots') is-invalid @enderror">
                                    <option value="">Use search engine default</option>
                                    <option value="index,follow" @selected($field('robots') === 'index,follow')>Index this page</option>
                                    <option value="noindex,follow" @selected($field('robots') === 'noindex,follow')>Do not index, follow links</option>
                                    <option value="noindex,nofollow" @selected($field('robots') === 'noindex,nofollow')>Do not index or follow links</option>
                                </select>
                                @error('robots') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6">
                                <label for="seoCanonical" class="form-label fw-semibold">Canonical URL</label>
                                <input id="seoCanonical" type="url" name="canonical_url" maxlength="2048" class="form-control @error('canonical_url') is-invalid @enderror"
                                    value="{{ $field('canonical_url') }}" placeholder="https://example.com/page">
                                @error('canonical_url') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12"><hr class="my-2"><h6 class="fw-bold mb-0">Social sharing preview</h6></div>
                            <div class="col-md-6">
                                <label for="seoOgTitle" class="form-label fw-semibold">Social title</label>
                                <input id="seoOgTitle" type="text" name="og_title" maxlength="255" class="form-control @error('og_title') is-invalid @enderror"
                                    value="{{ $field('og_title') }}" placeholder="Defaults to the SEO title">
                                @error('og_title') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-md-6">
                                <label for="seoOgImage" class="form-label fw-semibold">Social image URL</label>
                                <input id="seoOgImage" type="url" name="og_image_url" maxlength="2048" class="form-control @error('og_image_url') is-invalid @enderror"
                                    value="{{ $field('og_image_url') }}" placeholder="https://example.com/share-image.jpg">
                                @error('og_image_url') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12">
                                <label for="seoOgDescription" class="form-label fw-semibold">Social description</label>
                                <textarea id="seoOgDescription" name="og_description" rows="2" maxlength="1000" class="form-control @error('og_description') is-invalid @enderror"
                                    placeholder="Defaults to the meta description">{{ $field('og_description') }}</textarea>
                                @error('og_description') <div class="invalid-feedback">{{ $message }}</div> @enderror
                            </div>
                            <div class="col-12 pt-2">
                                <button type="submit" class="btn btn-primary-600">
                                    <iconify-icon icon="solar:diskette-outline" class="me-1"></iconify-icon> Save page SEO
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-xl-4">
            <div class="card border-0 radius-12">
                <div class="card-header bg-base border-bottom py-16 px-20"><h6 class="card-title mb-0 fw-bold">Search result preview</h6></div>
                <div class="card-body p-20">
                    <div class="small text-success-main mb-1">{{ config('app.url') }}{{ $page['path'] }}</div>
                    <div class="fw-semibold text-primary-600 mb-1">{{ $field('title', $page['label'].' — NutriBuddy') ?: $page['label'].' — NutriBuddy' }}</div>
                    <div class="small text-secondary-light">{{ $field('description', 'Add a concise description to preview how this page may appear in search results.') ?: 'Add a concise description to preview how this page may appear in search results.' }}</div>
                </div>
            </div>
            <div class="alert alert-info radius-8 mt-3 mb-0">
                These settings apply to the selected public page. Product detail pages and blog pages continue using their current editors.
            </div>
        </div>
    </div>
    @push('scripts')
        <script>
            document.getElementById('seoPageSelector')?.addEventListener('change', function () {
                const url = new URL(window.location.href);
                url.searchParams.set('page', this.value);
                window.location.href = url.toString();
            });
        </script>
    @endpush
@endsection
