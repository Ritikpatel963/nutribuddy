@props([
    'id' => 'pageContentSubTabs',
    'tabs' => [],
])

<div class="nb-subtabs-layout">
    <div class="nav nb-subtabs-sidebar" id="{{ $id }}" role="tablist" aria-orientation="vertical">
        @foreach ($tabs as $index => $tab)
            <button
                class="nav-link {{ $index === 0 ? 'active' : '' }}"
                id="{{ $tab['id'] }}-pill"
                data-bs-toggle="pill"
                data-bs-target="#{{ $tab['id'] }}"
                type="button"
                role="tab"
                aria-controls="{{ $tab['id'] }}"
                aria-selected="{{ $index === 0 ? 'true' : 'false' }}"
            >
                @if (! empty($tab['icon']))
                    <iconify-icon icon="{{ $tab['icon'] }}" class="fs-5 flex-shrink-0"></iconify-icon>
                @endif
                <span>{{ $tab['label'] }}</span>
            </button>
        @endforeach
    </div>

    <div class="tab-content min-w-0">
        {{ $slot }}
    </div>
</div>
