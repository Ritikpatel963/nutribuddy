@props([
    'tabs' => [],
    'formId' => 'productForm',
])

<style>
    .nb-form-tabs-bar {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 8px;
        margin-bottom: 20px;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.03);
        overflow-x: auto;
    }

    .nb-form-tabs-nav {
        display: flex;
        flex-wrap: nowrap;
        gap: 6px;
        min-width: max-content;
    }

    .nb-form-tabs-nav .nav-link {
        border: 0;
        border-radius: 10px;
        padding: 9px 15px;
        font-size: 13px;
        font-weight: 700;
        color: #475569;
        background: transparent;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        transition: background-color 0.16s ease, color 0.16s ease;
        white-space: nowrap;
    }

    .nb-form-tabs-nav .nav-link:hover {
        background: #f1f5f9;
        color: #0f172a;
    }

    .nb-form-tabs-nav .nav-link.active {
        background: #065f46;
        color: #ffffff;
        box-shadow: 0 4px 12px rgba(6, 95, 70, 0.22);
    }

    .nb-tab-error-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: #ef4444;
        display: inline-block;
    }

    /* Nested sub-pills inside Page Content */
    .nb-subtabs-layout {
        display: grid;
        grid-template-columns: 230px minmax(0, 1fr);
        gap: 20px;
        align-items: start;
    }

    .nb-subtabs-sidebar {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 10px;
        position: sticky;
        top: 86px;
        display: flex;
        flex-direction: column;
        gap: 4px;
    }

    .nb-subtabs-sidebar .nav-link {
        border: 0;
        border-radius: 10px;
        padding: 10px 12px;
        font-size: 13px;
        font-weight: 600;
        color: #475569;
        background: transparent;
        display: flex;
        align-items: center;
        gap: 10px;
        text-align: left;
        width: 100%;
        transition: background-color 0.15s ease, color 0.15s ease;
    }

    .nb-subtabs-sidebar .nav-link:hover {
        background: #f8fafc;
        color: #0f172a;
    }

    .nb-subtabs-sidebar .nav-link.active {
        background: #ecfdf5;
        color: #065f46;
        font-weight: 700;
    }

    @media (max-width: 991.98px) {
        .nb-subtabs-layout {
            grid-template-columns: minmax(0, 1fr);
        }

        .nb-subtabs-sidebar {
            position: static;
            flex-direction: row;
            overflow-x: auto;
        }

        .nb-subtabs-sidebar .nav-link {
            white-space: nowrap;
            width: auto;
        }
    }
</style>

<div class="nb-form-tabs-bar">
    <ul class="nav nb-form-tabs-nav" id="{{ $formId }}Tabs" role="tablist">
        @foreach ($tabs as $index => $tab)
            <li class="nav-item" role="presentation">
                <button
                    class="nav-link {{ $index === 0 ? 'active' : '' }}"
                    id="{{ $tab['id'] }}-tab"
                    data-bs-toggle="tab"
                    data-bs-target="#{{ $tab['id'] }}"
                    type="button"
                    role="tab"
                    aria-controls="{{ $tab['id'] }}"
                    aria-selected="{{ $index === 0 ? 'true' : 'false' }}"
                >
                    @if (! empty($tab['icon']))
                        <iconify-icon icon="{{ $tab['icon'] }}" class="fs-6"></iconify-icon>
                    @endif
                    <span>{{ $tab['label'] }}</span>
                </button>
            </li>
        @endforeach
    </ul>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById(@json($formId));
    const tabList = document.getElementById(@json($formId . 'Tabs'));
    if (!form || !tabList || typeof bootstrap === 'undefined' || !bootstrap.Tab) return;

    function activateTabChainFor(element) {
        const panes = [];
        let cursor = element ? element.closest('.tab-pane') : null;
        while (cursor) {
            panes.unshift(cursor);
            cursor = cursor.parentElement ? cursor.parentElement.closest('.tab-pane') : null;
        }

        panes.forEach((pane) => {
            if (!pane.id) return;
            const btn = form.querySelector(`[data-bs-toggle="tab"][data-bs-target="#${pane.id}"], [data-bs-toggle="pill"][data-bs-target="#${pane.id}"]`);
            if (btn) {
                bootstrap.Tab.getOrCreateInstance(btn).show();
            }
        });
    }

    const storageKey = 'nb-active-tab:' + window.location.pathname;
    const buttons = Array.from(tabList.querySelectorAll('[data-bs-toggle="tab"]'));
    let firstErrorEl = null;

    buttons.forEach((btn) => {
        const targetSelector = btn.getAttribute('data-bs-target');
        const pane = targetSelector ? document.querySelector(targetSelector) : null;
        if (!pane) return;

        const invalidEl = Array.from(pane.querySelectorAll('.text-danger, .is-invalid, [aria-invalid="true"]')).find((el) => {
            if (el.classList.contains('is-invalid') || el.getAttribute('aria-invalid') === 'true') return true;
            return !el.closest('label') && el.textContent.trim() !== '*';
        });

        if (invalidEl) {
            if (!firstErrorEl) firstErrorEl = invalidEl;
            if (!btn.querySelector('.nb-tab-error-dot')) {
                const dot = document.createElement('span');
                dot.className = 'nb-tab-error-dot';
                dot.title = 'Contains validation errors';
                btn.appendChild(dot);
            }
        }

        btn.addEventListener('shown.bs.tab', function () {
            try {
                sessionStorage.setItem(storageKey, targetSelector);
            } catch (e) {}
        });
    });

    if (firstErrorEl) {
        activateTabChainFor(firstErrorEl);
    } else {
        try {
            const saved = sessionStorage.getItem(storageKey);
            const savedBtn = saved ? tabList.querySelector(`[data-bs-target="${saved}"]`) : null;
            if (savedBtn) {
                bootstrap.Tab.getOrCreateInstance(savedBtn).show();
            }
        } catch (e) {}
    }

    // Reveal nested tabs + sub-tabs when HTML5 validation fails inside an inactive pane
    form.addEventListener('invalid', function (event) {
        const invalidEl = event.target;
        if (!invalidEl) return;
        activateTabChainFor(invalidEl);
        setTimeout(() => invalidEl.focus({ preventScroll: false }), 60);
    }, true);
});
</script>
