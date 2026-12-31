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
        display: flex !important;
        flex-direction: column !important;
    }
    .nb-admin-sidebar .nb-sidebar-head,
    .nb-admin-sidebar .nb-sidebar-scroll,
    .nb-admin-sidebar .nb-sidebar-footer {
        position: relative;
        z-index: 1;
    }
    .nb-admin-sidebar .nb-sidebar-head {
        flex-shrink: 0;
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        padding-bottom: 10px;
    }
    .nb-admin-sidebar .sidebar-logo {
        padding: 18px 18px 6px !important;
    }
    .nb-admin-sidebar .nb-sidebar-scroll {
        flex: 1 1 auto;
        min-height: 0;
        overflow-y: auto;
        padding: 10px 12px 14px !important;
        scrollbar-width: thin;
        scrollbar-color: rgba(255, 255, 255, 0.22) transparent;
    }
    .nb-admin-sidebar .nb-sidebar-scroll::-webkit-scrollbar {
        width: 5px;
    }
    .nb-admin-sidebar .nb-sidebar-scroll::-webkit-scrollbar-thumb {
        background: rgba(255, 255, 255, 0.22);
        border-radius: 999px;
    }
    .nb-admin-sidebar .sidebar-menu .nb-group-title {
        font-size: 10px !important;
        font-weight: 800 !important;
        letter-spacing: 0.09em !important;
        text-transform: uppercase;
        color: rgba(167, 243, 208, 0.62) !important;
        margin: 14px 6px 5px !important;
        padding: 0 8px !important;
    }
    .nb-admin-sidebar .sidebar-menu .nb-group-title:first-child {
        margin-top: 4px !important;
    }
    .nb-admin-sidebar .sidebar-menu > li > a {
        min-height: 40px !important;
        margin-bottom: 3px !important;
        padding: 8px 12px !important;
        font-size: 13.5px !important;
        font-weight: 600 !important;
        line-height: 1.3;
        border-radius: 10px !important;
        color: rgba(255, 255, 255, 0.9) !important;
        transition: background-color 0.16s ease, color 0.16s ease;
    }
    .nb-admin-sidebar .sidebar-menu > li > a:hover {
        background: rgba(255, 255, 255, 0.1) !important;
        color: #ffffff !important;
    }
    .nb-admin-sidebar .sidebar-menu > li.active-page > a,
    .nb-admin-sidebar .sidebar-menu > li > a.active-page,
    .nb-admin-sidebar .sidebar-menu > li.open > a,
    .nb-admin-sidebar .sidebar-menu > li.dropdown-open > a {
        background: rgba(16, 185, 129, 0.22) !important;
        box-shadow: inset 3px 0 0 #34d399;
        color: #ffffff !important;
    }
    .nb-admin-sidebar .sidebar-submenu {
        background: rgba(0, 0, 0, 0.18) !important;
        border: 1px solid rgba(255, 255, 255, 0.06);
        border-radius: 10px !important;
        padding: 6px !important;
        margin: 2px 0 8px !important;
    }
    .nb-admin-sidebar .sidebar-submenu .nb-submenu-section {
        font-size: 9.5px;
        font-weight: 700;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: rgba(167, 243, 208, 0.56);
        padding: 7px 10px 2px 26px;
        pointer-events: none;
        user-select: none;
        list-style: none;
    }
    .nb-admin-sidebar .sidebar-submenu .nb-submenu-section:first-child {
        padding-top: 2px;
    }
    .nb-admin-sidebar .sidebar-submenu li > a {
        padding: 6px 10px 6px 24px !important;
        font-size: 12.75px !important;
        font-weight: 500 !important;
        line-height: 1.3;
        border-radius: 7px !important;
        color: rgba(236, 253, 245, 0.82) !important;
    }
    .nb-admin-sidebar .sidebar-submenu li > a:hover {
        background: rgba(255, 255, 255, 0.1) !important;
        color: #ffffff !important;
    }
    .nb-admin-sidebar .sidebar-submenu li.active-page > a,
    .nb-admin-sidebar .sidebar-submenu li > a.active-page {
        background: rgba(16, 185, 129, 0.28) !important;
        color: #ffffff !important;
        font-weight: 700 !important;
    }
    .nb-admin-sidebar .nb-sidebar-footer {
        flex-shrink: 0;
        border-top: 1px solid rgba(255, 255, 255, 0.12);
        padding: 12px;
        background: rgba(0, 0, 0, 0.14);
    }
    .nb-admin-sidebar .nb-sidebar-logout {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 9px;
        width: 100%;
        padding: 9px 12px;
        border-radius: 10px;
        background: rgba(255, 255, 255, 0.08);
        border: 1px solid rgba(255, 255, 255, 0.16);
        color: #f8fafc !important;
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
        transition: background-color 0.16s ease, border-color 0.16s ease, color 0.16s ease;
    }
    .nb-admin-sidebar .nb-sidebar-logout .menu-icon {
        color: #fca5a5 !important;
        font-size: 17px;
        transition: color 0.16s ease;
    }
    .nb-admin-sidebar .nb-sidebar-logout:hover {
        background: rgba(239, 68, 68, 0.28);
        border-color: rgba(248, 113, 113, 0.55);
        color: #ffffff !important;
    }
    .nb-admin-sidebar .nb-sidebar-logout:hover .menu-icon {
        color: #ffffff !important;
    }
    /* Clean collapsed state */
    .sidebar.active .nb-group-title,
    .sidebar.active .nb-submenu-section,
    .sidebar.active .nb-sidebar-logout span,
    .sidebar.active .nb-sidebar-brand-text {
        display: none !important;
    }
    .sidebar.active .sidebar-menu > li > a {
        justify-content: center;
        padding: 10px 8px !important;
    }
    .sidebar.active .nb-sidebar-logout {
        padding: 9px 6px;
    }
</style>
