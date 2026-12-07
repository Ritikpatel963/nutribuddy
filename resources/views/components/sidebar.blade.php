@php
    $sideSectionLogo = \App\Models\Setting::get('side_section_logo');
    $sideSectionLogoExists = $sideSectionLogo && \Illuminate\Support\Facades\Storage::disk('public')->exists($sideSectionLogo);
    $sideSectionLogoUrl = $sideSectionLogoExists
        ? asset('storage/' . $sideSectionLogo) . '?v=' . \Illuminate\Support\Facades\Storage::disk('public')->lastModified($sideSectionLogo)
        : asset('img/logo.png');

    $navGroups = app(\App\Services\Admin\AdminNavigationService::class)->groups();
@endphp

<aside class="sidebar">
    <button type="button" class="sidebar-close-btn" aria-label="Close Sidebar">
        <i class="ri-close-line text-xl"></i>
    </button>
    <div>
        <a href="{{ route('admin.index') }}" class="sidebar-logo">
            <img src="{{ $sideSectionLogoUrl }}" alt="site logo" class="light-logo">
            <img src="{{ $sideSectionLogoUrl }}" alt="site logo" class="dark-logo">
            <img src="{{ asset('assets/images/logo-icon.png') }}" alt="site logo" class="logo-icon">
            <span class="nb-sidebar-brand-text">
                <strong>NutriBuddy</strong>
                <small>Admin Panel</small>
            </span>
        </a>
    </div>
    <div class="sidebar-menu-area">
        <ul class="sidebar-menu" id="sidebar-menu">
            @foreach ($navGroups as $group)
                <li class="sidebar-menu-group-title">{{ $group['title'] }}</li>

                @foreach ($group['items'] as $item)
                    @if (isset($item['children']))
                        @php($isOpen = (bool) ($item['active'] ?? false))
                        <li class="dropdown {{ $isOpen ? 'open dropdown-open' : '' }}">
                            <a href="javascript:void(0)">
                                <iconify-icon icon="{{ $item['icon'] }}" class="menu-icon"></iconify-icon>
                                <span>{{ $item['label'] }}</span>
                            </a>
                            <ul class="sidebar-submenu" @if ($isOpen) style="display: block;" @endif>
                                @foreach ($item['children'] as $child)
                                    @php($isChildActive = (bool) ($child['active'] ?? false))
                                    <li class="{{ $isChildActive ? 'active-page' : '' }}">
                                        <a href="{{ $child['url'] }}" class="{{ $isChildActive ? 'active-page' : '' }}">
                                            <i class="ri-circle-fill circle-icon {{ $child['dot'] ?? 'text-primary-600' }} w-auto"></i>
                                            {{ $child['label'] }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </li>
                    @else
                        @php($isItemActive = (bool) ($item['active'] ?? false))
                        <li class="{{ $isItemActive ? 'active-page' : '' }}">
                            <a href="{{ $item['url'] }}" class="{{ $isItemActive ? 'active-page' : '' }}">
                                <iconify-icon icon="{{ $item['icon'] }}" class="menu-icon"></iconify-icon>
                                <span>{{ $item['label'] }}</span>
                            </a>
                        </li>
                    @endif
                @endforeach
            @endforeach

            <li>
                <a href="javascript:void(0)"
                    onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
                    <iconify-icon icon="lucide:power" class="menu-icon"></iconify-icon>
                    <span>Log Out</span>
                </a>
            </li>
        </ul>
    </div>
</aside>
