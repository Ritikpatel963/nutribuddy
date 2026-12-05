@php
    $currentProduct = $product ?? null;
    $accordionTabs = old('accordion_tabs');

    if ($accordionTabs === null) {
        if ($currentProduct && !empty($currentProduct->accordion_tabs)) {
            $accordionTabs = $currentProduct->accordion_tabs;
        } else {
            $descDefault = $currentProduct && !empty(trim((string)$currentProduct->description))
                ? $currentProduct->description
                : '<p>NutriBuddy brings delicious and scientifically formulated daily nutrition for growing kids.</p>';

            $howToUse = '<p>Follow the serving instructions printed on the product pack. For children, use under adult supervision.</p>';
            if ($currentProduct && $currentProduct->dosage) {
                $howToUse = '<p>' . e($currentProduct->dosage) . '</p>' . ($currentProduct->routine ? '<p>' . e($currentProduct->routine) . '</p>' : '');
            }

            $accordionTabs = [
                [
                    'title' => 'Product description',
                    'content' => $descDefault,
                ],
                [
                    'title' => 'What’s inside?',
                    'content' => '<p>Made with carefully selected premium ingredients and essential vitamins for your daily wellness routine.</p>',
                ],
                [
                    'title' => 'How do I use it?',
                    'content' => $howToUse,
                ],
                [
                    'title' => 'How does Subscribe & Save work?',
                    'content' => '<p>Choose a 2, 3, or 4 month plan for monthly delivery. Your first box is charged at the one-time price; the lower plan price applies from month 2. You can cancel anytime.</p>',
                ],
                [
                    'title' => 'What are the shipping and return policies?',
                    'content' => "<p>Free shipping is available on orders of ₹1,000 or more. Cash on delivery is available where serviceable. Delivery dates depend on your location.</p><p>For return or damage assistance, contact NutriBuddy support with your order details and product photos.</p>",
                ],
            ];
        }
    }
@endphp

<script src="https://cdn.ckeditor.com/ckeditor5/41.1.0/classic/ckeditor.js"></script>

<style>
    .accordion-tab-card {
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        background: #ffffff;
        overflow: hidden;
        transition: border-color 0.16s ease, box-shadow 0.16s ease;
    }

    .accordion-tab-card:hover {
        border-color: #cbd5e1;
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.04);
    }

    .accordion-tab-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding: 12px 14px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
    }

    .accordion-tab-card.is-collapsed .accordion-tab-head {
        background: #ffffff;
        border-bottom-color: transparent;
    }

    .accordion-tab-card.is-collapsed .accordion-tab-body {
        display: none;
    }

    .accordion-tab-body {
        padding: 14px;
    }

    .accordion-tab-chevron {
        transition: transform 0.2s ease;
    }

    .accordion-tab-card:not(.is-collapsed) .accordion-tab-chevron {
        transform: rotate(180deg);
    }

    .accordion-tab-card .ck-editor__editable_inline {
        min-height: 120px;
        font-size: 14px;
        line-height: 1.6;
        border-bottom-left-radius: 8px !important;
        border-bottom-right-radius: 8px !important;
    }

    .accordion-tab-card .ck.ck-toolbar {
        border-top-left-radius: 8px !important;
        border-top-right-radius: 8px !important;
        background: #f8fafc;
        border-color: #e2e8f0;
    }
</style>

<div class="card border-0 radius-12 mb-24 shadow-sm">
    <div class="card-header bg-base border-bottom d-flex justify-content-between align-items-center py-16 px-24 flex-wrap gap-2">
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-primary-50 text-primary-600 p-2 rounded-2 d-flex align-items-center justify-content-center" style="width:36px;height:36px;">
                <iconify-icon icon="lucide:list-collapse" class="fs-5"></iconify-icon>
            </span>
            <div class="d-flex align-items-center gap-2">
                <h5 class="card-title mb-0">Accordion Descriptions</h5>
                <span class="badge bg-light text-secondary border rounded-pill" id="accordionCountBadge">0 tabs</span>
            </div>
        </div>
        <div class="d-flex align-items-center gap-2">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="toggleAllAccordionTabsBtn" style="display:none;">
                Expand All
            </button>
            <button type="button" class="btn btn-primary-600 btn-sm px-3 d-inline-flex align-items-center gap-1" id="addAccordionTabBtn">
                <iconify-icon icon="lucide:plus" style="font-size: 15px;"></iconify-icon> Add Tab
            </button>
        </div>
    </div>

    <div class="card-body p-24">
        <div id="accordionTabsContainer" class="d-flex flex-column gap-2"></div>

        <div id="noAccordionTabsMsg" class="text-center py-4 text-muted bg-light-soft rounded-12 border border-dashed" style="display: none;">
            <iconify-icon icon="lucide:list-collapse" class="fs-2 opacity-25"></iconify-icon>
            <p class="mt-2 mb-0 small">No accordion sections configured. Click <strong>Add Tab</strong> to add one.</p>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const tabsContainer = document.getElementById('accordionTabsContainer');
    const noTabsMsg = document.getElementById('noAccordionTabsMsg');
    const addTabBtn = document.getElementById('addAccordionTabBtn');
    const toggleAllBtn = document.getElementById('toggleAllAccordionTabsBtn');
    const countBadge = document.getElementById('accordionCountBadge');

    if (!tabsContainer) return;

    let accordionTabIndex = 0;
    const tabEditors = new Map();

    function syncAccordionState() {
        const count = tabsContainer.children.length;
        if (noTabsMsg) {
            noTabsMsg.style.display = count > 0 ? 'none' : 'block';
        }
        if (countBadge) {
            countBadge.textContent = `${count} tab${count === 1 ? '' : 's'}`;
        }
        if (toggleAllBtn) {
            toggleAllBtn.style.display = count > 1 ? 'inline-flex' : 'none';
            const anyCollapsed = !!tabsContainer.querySelector('.accordion-tab-card.is-collapsed');
            toggleAllBtn.textContent = anyCollapsed ? 'Expand All' : 'Collapse All';
        }
        tabsContainer.querySelectorAll('.accordion-tab-card').forEach((c, idx) => {
            const badge = c.querySelector('.tab-number-badge');
            if (badge) badge.textContent = '#' + (idx + 1);
        });
    }

    function initCkEditor(textarea, initialContent = '') {
        if (!window.ClassicEditor) return Promise.resolve(null);

        return ClassicEditor.create(textarea, {
            toolbar: [
                'heading', '|',
                'bold', 'italic', 'link', '|',
                'bulletedList', 'numberedList', '|',
                'blockQuote', 'insertTable', '|',
                'undo', 'redo'
            ]
        }).then(editor => {
            if (initialContent) {
                editor.setData(initialContent);
            }
            editor.model.document.on('change:data', () => {
                textarea.value = editor.getData();
            });
            return editor;
        }).catch(err => {
            console.error('CKEditor initialization error:', err);
            return null;
        });
    }

    function addAccordionTab(title = '', content = '', startExpanded = false) {
        const index = accordionTabIndex++;
        const card = document.createElement('div');
        card.className = 'accordion-tab-card' + (startExpanded ? '' : ' is-collapsed');
        card.dataset.cardIndex = index;

        card.innerHTML = `
            <div class="accordion-tab-head">
                <div class="d-flex align-items-center gap-2 flex-grow-1 min-w-0">
                    <span class="badge bg-primary-50 text-primary-600 px-2 py-1 tab-number-badge fw-bold">#1</span>
                    <input type="text" name="accordion_tabs[${index}][title]" class="form-control form-control-sm fw-semibold bg-white tab-title-input" placeholder="Accordion Title (e.g. Product description)" required>
                </div>
                <div class="d-flex align-items-center gap-1 flex-shrink-0">
                    <button type="button" class="btn btn-light btn-sm px-2 toggle-tab-btn" title="Expand / Collapse">
                        <iconify-icon icon="lucide:chevron-down" class="accordion-tab-chevron" style="font-size: 14px;"></iconify-icon>
                    </button>
                    <button type="button" class="btn btn-light btn-sm px-2 move-tab-up-btn" title="Move Up">
                        <iconify-icon icon="lucide:arrow-up" style="font-size: 14px;"></iconify-icon>
                    </button>
                    <button type="button" class="btn btn-light btn-sm px-2 move-tab-down-btn" title="Move Down">
                        <iconify-icon icon="lucide:arrow-down" style="font-size: 14px;"></iconify-icon>
                    </button>
                    <button type="button" class="btn btn-soft-danger btn-sm px-2 delete-tab-btn" title="Delete Tab">
                        <iconify-icon icon="lucide:trash-2" style="font-size: 14px;"></iconify-icon>
                    </button>
                </div>
            </div>
            <div class="accordion-tab-body">
                <textarea name="accordion_tabs[${index}][content]" class="tab-content-textarea d-none"></textarea>
                <div class="ckeditor-mount"></div>
            </div>
        `;

        const titleInput = card.querySelector('.tab-title-input');
        const textarea = card.querySelector('.tab-content-textarea');
        const mount = card.querySelector('.ckeditor-mount');

        titleInput.value = title;
        textarea.value = content;

        const editorTextarea = document.createElement('textarea');
        mount.appendChild(editorTextarea);

        initCkEditor(editorTextarea, content).then(editor => {
            if (editor) {
                tabEditors.set(card, { editor, textarea, editorTextarea });
                editor.model.document.on('change:data', () => {
                    textarea.value = editor.getData();
                });
            }
        });

        card.querySelector('.toggle-tab-btn').addEventListener('click', () => {
            card.classList.toggle('is-collapsed');
            syncAccordionState();
        });

        card.querySelector('.delete-tab-btn').addEventListener('click', () => {
            const entry = tabEditors.get(card);
            if (entry && entry.editor) {
                entry.editor.destroy().catch(() => {});
            }
            tabEditors.delete(card);
            card.remove();
            syncAccordionState();
        });

        card.querySelector('.move-tab-up-btn').addEventListener('click', () => {
            const prev = card.previousElementSibling;
            if (prev) swapTabCards(card, prev);
        });

        card.querySelector('.move-tab-down-btn').addEventListener('click', () => {
            const next = card.nextElementSibling;
            if (next) swapTabCards(card, next);
        });

        tabsContainer.appendChild(card);
        syncAccordionState();
        return card;
    }

    function swapTabCards(cardA, cardB) {
        const titleA = cardA.querySelector('.tab-title-input');
        const titleB = cardB.querySelector('.tab-title-input');
        const entryA = tabEditors.get(cardA);
        const entryB = tabEditors.get(cardB);

        const tempTitle = titleA.value;
        titleA.value = titleB.value;
        titleB.value = tempTitle;

        if (entryA && entryB && entryA.editor && entryB.editor) {
            const contentA = entryA.editor.getData();
            const contentB = entryB.editor.getData();

            entryA.editor.setData(contentB);
            entryB.editor.setData(contentA);

            entryA.textarea.value = contentB;
            entryB.textarea.value = contentA;
        }
    }

    if (addTabBtn) {
        addTabBtn.addEventListener('click', () => {
            const card = addAccordionTab('', '', true);
            const titleInput = card.querySelector('.tab-title-input');
            if (titleInput) titleInput.focus();
        });
    }

    if (toggleAllBtn) {
        toggleAllBtn.addEventListener('click', () => {
            const shouldExpand = !!tabsContainer.querySelector('.accordion-tab-card.is-collapsed');
            tabsContainer.querySelectorAll('.accordion-tab-card').forEach((card) => {
                card.classList.toggle('is-collapsed', !shouldExpand);
            });
            syncAccordionState();
        });
    }

    const form = tabsContainer.closest('form');
    if (form) {
        form.addEventListener('submit', function () {
            tabEditors.forEach(({ editor, textarea }) => {
                if (editor && textarea) {
                    textarea.value = editor.getData();
                }
            });
        });
    }

    const initialTabs = @json($accordionTabs);
    if (initialTabs && initialTabs.length > 0) {
        initialTabs.forEach((tab, idx) => {
            addAccordionTab(tab.title || '', tab.content || '', idx === 0);
        });
    } else {
        syncAccordionState();
    }
});
</script>
