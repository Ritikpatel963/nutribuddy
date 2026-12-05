@props([
    'action',
    'placeholder' => 'Search...',
])

<form method="GET" action="{{ $action }}" class="d-flex flex-wrap align-items-center gap-2">
    {{ $slot ?? '' }}
    <div class="input-group input-group-sm" style="width: 240px;">
        <input type="text"
               name="search"
               value="{{ request('search') }}"
               class="form-control"
               placeholder="{{ $placeholder }}"
               aria-label="{{ $placeholder }}">
        <button type="submit" class="btn btn-primary-600" aria-label="Search">
            <i class="ri-search-line"></i>
        </button>
    </div>
    @if (request()->filled('search') || request()->hasAny(['category_id', 'status', 'state', 'city']))
        <a href="{{ $action }}" class="btn btn-sm btn-outline-secondary">Reset</a>
    @endif
</form>
