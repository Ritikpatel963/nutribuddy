@php
    $brand = \App\Support\StorefrontSettings::resolve();
    $navGroups = app(\App\Services\Admin\AdminNavigationService::class)->groups();
@endphp

<aside class="sidebar nb-admin-sidebar">
    <button type="button" class="sidebar-close-btn" aria-label="Close Sidebar">
        <i class="ri-close-line text-xl"></i>
    </button>
    <div class="nb-sidebar-head">
        <a href="{{ route('admin.index') }}" class="sidebar-logo">
            <img src="{{ $brand['logoUrl'] }}" alt="{{ $brand['siteName'] }}" class="light-logo">
            <img src="{{ $brand['logoUrl'] }}" alt="{{ $brand['siteName'] }}" class="dark-logo">
            <img src="{{ asset('assets/images/logo-icon.png') }}" alt="{{ $brand['siteName'] }}" class="logo-icon">
            <span class="nb-sidebar-brand-text">
                <strong>{{ $brand['siteName'] }}</strong>
                <small>Admin Panel</small>
            </span>
        </a>
    </div>

    <div class="sidebar-menu-area nb-sidebar-scroll">
        <ul class="sidebar-menu" id="sidebar-menu">
            @foreach ($navGroups as $group)
                <li class="sidebar-menu-group-title nb-group-title">{{ $group['title'] }}</li>

                @foreach ($group['items'] as $item)
                    @if (isset($item['children']))
                        @php($isOpen = (bool) ($item['active'] ?? false))
                        <li class="dropdown {{ $isOpen ? 'open dropdown-open' : '' }}">
                            <a href="javascript:void(0)">
                                <iconify-icon icon="{{ $item['icon'] }}" class="menu-icon"></iconify-icon>
                                <span>{{ $item['label'] }}</span>
                            </a>
                            <ul class="sidebar-submenu" @if ($isOpen) style="display: block;" @endif>
                                @php($lastSection = null)
                                @foreach ($item['children'] as $child)
                                    @php($childSection = $child['section'] ?? null)
                                    @if ($childSection && $childSection !== $lastSection)
                                        <li class="nb-submenu-section" aria-hidden="true">{{ $childSection }}</li>
                                        @php($lastSection = $childSection)
                                    @endif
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
        </ul>
    </div>

    <div class="nb-sidebar-footer">
        <a href="javascript:void(0)" class="nb-sidebar-logout"
            onclick="event.preventDefault(); document.getElementById('logout-form').submit();">
            <iconify-icon icon="lucide:power" class="menu-icon"></iconify-icon>
            <span>Log Out</span>
        </a>
    </div>
</aside>

<style>
    .nb-admin-sidebar {
        display: flex;
        flex-direction: column;
    }
    .nb-admin-sidebar .nb-sidebar-head {
        flex-shrink: 0;
    }
    .nb-admin-sidebar .nb-sidebar-scroll {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
        padding-bottom: 12px;
        scrollbar-width: thin;
        scrollbar-color: rgba(100, 116, 139, 0.25) transparent;
    }
    .nb-admin-sidebar .nb-sidebar-scroll::-webkit-scrollbar {
        width: 5px;
    }
    .nb-admin-sidebar .nb-sidebar-scroll::-webkit-scrollbar-thumb {
        background: rgba(100, 116, 139, 0.25);
        border-radius: 999px;
    }
    .nb-admin-sidebar .sidebar-menu .nb-group-title {
        font-size: 10px !important;
        font-weight: 700 !important;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: #94a3b8 !important;
        margin: 14px 12px 4px !important;
        padding: 0 4px !important;
    }
    .nb-admin-sidebar .sidebar-menu .nb-group-title:first-child {
        margin-top: 6px !important;
    }
    .nb-admin-sidebar .sidebar-menu > li > a {
        padding: 8px 12px !important;
        font-size: 13.5px !important;
        line-height: 1.3;
        border-radius: 8px;
    }
    .nb-admin-sidebar .sidebar-submenu {
        padding-top: 2px !important;
        padding-bottom: 4px !important;
        margin-top: 2px !important;
    }
    .nb-admin-sidebar .sidebar-submenu .nb-submenu-section {
        font-size: 9.5px;
        font-weight: 700;
        letter-spacing: 0.07em;
        text-transform: uppercase;
        color: #94a3b8;
        padding: 8px 12px 2px 32px;
        pointer-events: none;
        user-select: none;
        list-style: none;
    }
    .nb-admin-sidebar .sidebar-submenu .nb-submenu-section:first-child {
        padding-top: 4px;
    }
    .nb-admin-sidebar .sidebar-submenu li > a {
        padding: 5.5px 12px 5.5px 28px !important;
        font-size: 13px !important;
        line-height: 1.3;
    }
    .nb-admin-sidebar .nb-sidebar-footer {
        flex-shrink: 0;
        border-top: 1px solid rgba(148, 163, 184, 0.22);
        padding: 10px 14px;
    }
    .nb-admin-sidebar .nb-sidebar-logout {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 8px 12px;
        border-radius: 8px;
        color: #dc2626;
        font-size: 13.5px;
        font-weight: 600;
        text-decoration: none;
        transition: background-color 0.15s ease;
    }
    .nb-admin-sidebar .nb-sidebar-logout:hover {
        background-color: rgba(220, 38, 38, 0.08);
    }
    .sidebar.active .nb-submenu-section,
    .sidebar.active .nb-sidebar-logout span {
        display: none;
    }
</style>
