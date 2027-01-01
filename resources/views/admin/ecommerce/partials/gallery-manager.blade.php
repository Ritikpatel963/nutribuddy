@php
    /** @var \App\Models\Product|null $product */
    $galleryProduct = $product ?? null;
    $galleryTitle = $title ?? 'Product Gallery';
    $gallerySubtitle = $subtitle ?? 'Drag any image (saved or newly uploaded) to reorder. #1 is shown first as the Primary image.';
    $existingImages = $galleryProduct
        ? $galleryProduct->images->sortBy([['is_primary', 'desc'], ['sort_order', 'asc'], ['id', 'asc']])->values()
        : collect();
    $reorderUrl = $galleryProduct ? route('admin.ecommerce.products.images.reorder', $galleryProduct) : '';
    $csrfToken = csrf_token();
@endphp

<div class="card border-0 radius-12 mb-24 nb-gallery-card"
    data-nb-gallery
    data-reorder-url="{{ $reorderUrl }}"
    data-csrf="{{ $csrfToken }}">
    <div class="card-header bg-base border-bottom py-16 px-24 d-flex justify-content-between align-items-center flex-wrap gap-2">
        <div>
            <h5 class="card-title mb-0">{{ $galleryTitle }}</h5>
            <small class="text-secondary">{{ $gallerySubtitle }}</small>
        </div>
        <div class="d-flex align-items-center gap-3 flex-wrap">
            <span class="badge bg-success-100 text-success-600 px-2 py-1 text-xs d-none" data-gallery-status></span>
            @if ($galleryProduct)
                <div class="form-check m-0">
                    <input type="hidden" name="make_uploaded_primary" value="0">
                    <input class="form-check-input" type="checkbox" name="make_uploaded_primary" value="1"
                        id="makeUploadedPrimary" {{ $existingImages->isEmpty() ? 'checked' : '' }}>
                    <label class="form-check-label small fw-semibold" for="makeUploadedPrimary">Make first uploaded image Primary</label>
                </div>
            @endif
        </div>
    </div>
    <div class="card-body p-24">
        <div class="upload-area border-dashed radius-12 p-24 text-center cursor-pointer bg-white transition-base border-2"
            id="dropZone" role="button" tabindex="0">
            <input type="file" name="images[]" id="images" class="d-none" multiple accept="image/*">
            <div class="mb-8">
                <iconify-icon icon="solar:camera-add-bold" class="text-primary-600" style="font-size: 2.4rem;"></iconify-icon>
            </div>
            <h6 class="mb-2 text-dark fw-bold">Click to upload or drag &amp; drop images</h6>
            <p class="text-secondary small mb-0">JPG, PNG, or WebP · Auto-resized &amp; converted to WebP for fast loading</p>
        </div>

        <div class="mt-20 {{ $existingImages->isEmpty() ? 'd-none' : '' }}" data-gallery-section>
            <div class="d-flex align-items-center justify-content-between mb-10 flex-wrap gap-2">
                <span class="text-xs fw-bold text-uppercase text-secondary">
                    Gallery Images <span class="text-muted fw-normal">(drag saved or new images anywhere, or use arrows)</span>
                </span>
                <span class="text-xs text-muted" data-gallery-count>{{ $existingImages->count() }} image(s)</span>
            </div>

            {{-- Single unified grid mixing BOTH saved DB images and newly selected upload previews --}}
            <div id="existingImages" class="row g-3" data-unified-grid>
                @foreach ($existingImages as $idx => $img)
                    @php
                        $galleryImgUrl = \App\Models\Product::resolveImageUrl($img->image_path);
                    @endphp
                    <div class="col-6 col-sm-4 col-md-3 col-lg-2 nb-gallery-item"
                        draggable="true"
                        data-item-type="existing"
                        data-image-id="{{ $img->id }}"
                        data-delete-url="{{ route('admin.ecommerce.products.images.destroy', $img) }}">
                        <input type="hidden" name="image_order[]" value="{{ $img->id }}" data-legacy-order>
                        <input type="hidden" name="gallery_order[]" value="existing:{{ $img->id }}" data-gallery-token>
                        <div class="nb-gallery-tile radius-12 overflow-hidden border bg-white h-100 d-flex flex-column position-relative">
                            <span class="nb-gallery-order badge {{ $idx === 0 ? 'bg-primary-600 text-white' : 'bg-dark bg-opacity-75 text-white' }}" data-order-badge>
                                {{ $idx === 0 ? '#1 · Primary' : '#' . ($idx + 1) }}
                            </span>
                            <span class="nb-gallery-grip" title="Drag to reorder" aria-hidden="true">⋮⋮</span>
                            <button type="button" class="nb-gallery-remove" data-remove-item aria-label="Remove image" title="Remove image">
                                &times;
                            </button>
                            <img src="{{ $galleryImgUrl ?: asset('assets/images/logo-icon.png') }}"
                                class="w-100 object-fit-cover nb-gallery-thumb"
                                alt="{{ $galleryProduct->name }}"
                                draggable="false">
                            <div class="nb-gallery-footer d-flex align-items-center justify-content-between gap-1 px-2 py-6 border-top bg-light">
                                <div class="d-flex gap-1">
                                    <button type="button" class="nb-gallery-move" data-move="prev" title="Move left" aria-label="Move left">&larr;</button>
                                    <button type="button" class="nb-gallery-move" data-move="next" title="Move right" aria-label="Move right">&rarr;</button>
                                </div>
                                <label class="d-inline-flex align-items-center gap-1 small fw-semibold cursor-pointer m-0 text-nowrap">
                                    <input type="radio" name="primary_image_id" value="{{ $img->id }}" {{ $img->is_primary ? 'checked' : '' }} data-primary-radio>
                                    <span data-primary-label>{{ $img->is_primary ? 'Primary' : 'Main' }}</span>
                                </label>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>

<style>
    .nb-gallery-card .nb-gallery-tile {
        transition: transform 0.14s ease, box-shadow 0.14s ease, border-color 0.14s ease;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.05);
    }
    .nb-gallery-card .nb-gallery-item[data-item-type="new"] .nb-gallery-tile {
        border-color: rgba(16, 185, 129, 0.55) !important;
        box-shadow: 0 0 0 1px rgba(16, 185, 129, 0.25);
    }
    .nb-gallery-card .nb-gallery-item {
        cursor: grab;
    }
    .nb-gallery-card .nb-gallery-item.is-dragging {
        opacity: 0.42;
        cursor: grabbing;
    }
    .nb-gallery-card .nb-gallery-item.is-drop-target .nb-gallery-tile {
        border-color: #10b981 !important;
        box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.3);
        transform: translateY(-2px);
    }
    .nb-gallery-card .nb-gallery-thumb {
        aspect-ratio: 1 / 1;
        user-select: none;
        background: #f8fafc;
    }
    .nb-gallery-card .nb-gallery-order {
        position: absolute;
        top: 6px;
        left: 6px;
        z-index: 4;
        font-size: 10px;
        font-weight: 700;
        padding: 3px 7px;
        border-radius: 999px;
        pointer-events: none;
    }
    .nb-gallery-card .nb-gallery-new-tag {
        position: absolute;
        bottom: 40px;
        left: 6px;
        z-index: 4;
        font-size: 9px;
        font-weight: 800;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        background: #059669;
        color: #fff;
        padding: 2px 6px;
        border-radius: 5px;
        pointer-events: none;
    }
    .nb-gallery-card .nb-gallery-grip {
        position: absolute;
        top: 5px;
        right: 34px;
        z-index: 4;
        font-size: 13px;
        font-weight: 800;
        line-height: 1;
        color: #fff;
        background: rgba(15, 23, 42, 0.58);
        padding: 4px 5px;
        border-radius: 6px;
        pointer-events: none;
    }
    .nb-gallery-card .nb-gallery-remove {
        position: absolute;
        top: 5px;
        right: 5px;
        z-index: 5;
        width: 24px;
        height: 24px;
        border-radius: 50%;
        border: 1px solid #fecaca;
        background: rgba(255, 255, 255, 0.96);
        color: #dc2626;
        font-size: 16px;
        font-weight: 700;
        line-height: 1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0;
        cursor: pointer;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.14);
        transition: background-color 0.14s ease, color 0.14s ease;
    }
    .nb-gallery-card .nb-gallery-remove:hover {
        background: #dc2626;
        border-color: #dc2626;
        color: #fff;
    }
    .nb-gallery-card .nb-gallery-move {
        width: 22px;
        height: 22px;
        border-radius: 6px;
        border: 1px solid #cbd5e1;
        background: #fff;
        color: #334155;
        font-size: 11px;
        line-height: 1;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0;
        cursor: pointer;
    }
    .nb-gallery-card .nb-gallery-move:hover:not(:disabled) {
        border-color: #10b981;
        color: #065f46;
        background: #ecfdf5;
    }
    .nb-gallery-card .nb-gallery-move:disabled {
        opacity: 0.35;
        cursor: not-allowed;
    }
</style>

<script>
    (function () {
        function initNbGallery(root) {
            if (!root || root.dataset.nbGalleryReady === '1') return;
            root.dataset.nbGalleryReady = '1';

            const reorderUrl = root.dataset.reorderUrl || '';
            const csrf = root.dataset.csrf || '';
            const statusBadge = root.querySelector('[data-gallery-status]');
            const dropZone = root.querySelector('#dropZone');
            const fileInput = root.querySelector('#images');
            const section = root.querySelector('[data-gallery-section]');
            const grid = root.querySelector('[data-unified-grid]');
            const countEl = root.querySelector('[data-gallery-count]');
            const makeUploadedPrimaryCheckbox = root.querySelector('#makeUploadedPrimary');

            // Each File keeps a stable object URL so reordering never flickers thumbnails.
            const fileUrlMap = new WeakMap();
            const fileByCard = new WeakMap();
            let dragItem = null;
            let statusTimer = null;

            function getObjectUrl(file) {
                if (!fileUrlMap.has(file)) {
                    fileUrlMap.set(file, URL.createObjectURL(file));
                }
                return fileUrlMap.get(file);
            }

            function showStatus(text, tone) {
                if (!statusBadge) return;
                if (statusTimer) clearTimeout(statusTimer);
                statusBadge.textContent = text;
                const cls = tone === 'error'
                    ? 'bg-danger-100 text-danger-600'
                    : (tone === 'warn' ? 'bg-warning-100 text-warning-600' : 'bg-success-100 text-success-600');
                statusBadge.className = 'badge px-2 py-1 text-xs ' + cls;
                if (tone !== 'warn') {
                    statusTimer = setTimeout(() => statusBadge.classList.add('d-none'), 2600);
                }
            }

            function allItems() {
                return grid ? Array.from(grid.querySelectorAll('.nb-gallery-item')) : [];
            }

            function hasNewItems() {
                return allItems().some(el => el.dataset.itemType === 'new');
            }

            // Re-syncs input.files + gallery_order[] tokens + image_order[] + #1/Primary badges in exact DOM order.
            function syncGalleryState() {
                if (!grid) return;
                const items = allItems();
                const dt = new DataTransfer();
                let newIndex = 0;

                items.forEach((item, pos) => {
                    const type = item.dataset.itemType;
                    let tokenInput = item.querySelector('[data-gallery-token]');
                    if (!tokenInput) {
                        tokenInput = document.createElement('input');
                        tokenInput.type = 'hidden';
                        tokenInput.name = 'gallery_order[]';
                        tokenInput.dataset.galleryToken = '1';
                        item.prepend(tokenInput);
                    }

                    if (type === 'new') {
                        const file = fileByCard.get(item);
                        if (file) {
                            dt.items.add(file);
                            tokenInput.value = 'new:' + newIndex;
                            item.dataset.newIndex = String(newIndex);
                            newIndex++;
                        }
                    } else {
                        tokenInput.value = 'existing:' + (item.dataset.imageId || '');
                    }

                    const badge = item.querySelector('[data-order-badge]');
                    if (badge) {
                        badge.textContent = pos === 0 ? '#1 · Primary' : '#' + (pos + 1);
                        badge.className = 'nb-gallery-order badge ' + (pos === 0 ? 'bg-primary-600 text-white' : 'bg-dark bg-opacity-75 text-white');
                    }

                    const radio = item.querySelector('[data-primary-radio]');
                    const label = item.querySelector('[data-primary-label]');
                    if (radio) radio.checked = pos === 0;
                    if (label) label.textContent = pos === 0 ? 'Primary' : 'Main';

                    const prevBtn = item.querySelector('[data-move="prev"]');
                    const nextBtn = item.querySelector('[data-move="next"]');
                    if (prevBtn) prevBtn.disabled = pos === 0;
                    if (nextBtn) nextBtn.disabled = pos === items.length - 1;
                });

                if (fileInput) {
                    fileInput.files = dt.files;
                }

                if (countEl) {
                    const newCount = newIndex;
                    countEl.textContent = items.length + ' image(s)' + (newCount > 0 ? ' · ' + newCount + ' new' : '');
                }
                if (section) {
                    section.classList.toggle('d-none', items.length === 0);
                }

                // If user manually moved an existing image to slot #1 while make_uploaded_primary was checked, uncheck it so their drag wins!
                if (makeUploadedPrimaryCheckbox && items.length > 0 && items[0].dataset.itemType === 'existing') {
                    makeUploadedPrimaryCheckbox.checked = false;
                }
            }

            async function handleOrderChanged() {
                syncGalleryState();
                const items = allItems();
                if (items.length === 0) return;

                // When new unsaved files are mixed into the grid, save the unified order atomically on form submit.
                if (hasNewItems() || !reorderUrl) {
                    showStatus('Unsaved order — click Save Changes', 'warn');
                    return;
                }

                const imageIds = items
                    .filter(el => el.dataset.itemType === 'existing')
                    .map(el => parseInt(el.dataset.imageId, 10))
                    .filter(Boolean);

                if (imageIds.length === 0) return;

                showStatus('Saving order...', 'ok');
                try {
                    const res = await fetch(reorderUrl, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrf,
                        },
                        body: JSON.stringify({ image_ids: imageIds }),
                    });
                    if (!res.ok) throw new Error('Failed');
                    showStatus('Order saved', 'ok');
                } catch (_) {
                    showStatus('Save failed — click Save Changes', 'error');
                }
            }

            function buildNewFileCard(file) {
                const col = document.createElement('div');
                col.className = 'col-6 col-sm-4 col-md-3 col-lg-2 nb-gallery-item';
                col.draggable = true;
                col.dataset.itemType = 'new';
                fileByCard.set(col, file);

                const tile = document.createElement('div');
                tile.className = 'nb-gallery-tile radius-12 overflow-hidden border bg-white h-100 d-flex flex-column position-relative';

                const badge = document.createElement('span');
                badge.className = 'nb-gallery-order badge bg-dark bg-opacity-75 text-white';
                badge.dataset.orderBadge = '1';

                const newTag = document.createElement('span');
                newTag.className = 'nb-gallery-new-tag';
                newTag.textContent = 'New';

                const grip = document.createElement('span');
                grip.className = 'nb-gallery-grip';
                grip.setAttribute('aria-hidden', 'true');
                grip.textContent = '⋮⋮';

                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'nb-gallery-remove';
                removeBtn.dataset.removeItem = '1';
                removeBtn.setAttribute('aria-label', 'Remove selected image');
                removeBtn.title = 'Remove image';
                removeBtn.innerHTML = '&times;';

                const img = document.createElement('img');
                img.src = getObjectUrl(file);
                img.alt = file.name;
                img.draggable = false;
                img.className = 'w-100 object-fit-cover nb-gallery-thumb';

                const footer = document.createElement('div');
                footer.className = 'nb-gallery-footer d-flex align-items-center justify-content-between gap-1 px-2 py-6 border-top bg-light';

                const arrows = document.createElement('div');
                arrows.className = 'd-flex gap-1';

                const prevBtn = document.createElement('button');
                prevBtn.type = 'button';
                prevBtn.className = 'nb-gallery-move';
                prevBtn.dataset.move = 'prev';
                prevBtn.title = 'Move left';
                prevBtn.setAttribute('aria-label', 'Move left');
                prevBtn.innerHTML = '&larr;';

                const nextBtn = document.createElement('button');
                nextBtn.type = 'button';
                nextBtn.className = 'nb-gallery-move';
                nextBtn.dataset.move = 'next';
                nextBtn.title = 'Move right';
                nextBtn.setAttribute('aria-label', 'Move right');
                nextBtn.innerHTML = '&rarr;';

                arrows.append(prevBtn, nextBtn);

                const nameEl = document.createElement('span');
                nameEl.className = 'text-xs text-muted text-truncate';
                nameEl.style.maxWidth = '85px';
                nameEl.title = file.name;
                nameEl.textContent = file.name;

                footer.append(arrows, nameEl);
                tile.append(badge, newTag, grip, removeBtn, img, footer);
                col.appendChild(tile);

                return col;
            }

            function appendFiles(fileList) {
                if (!grid) return;
                const images = Array.from(fileList || []).filter(f => f && f.type && f.type.startsWith('image/'));
                if (!images.length) return;

                images.forEach(file => {
                    const card = buildNewFileCard(file);
                    grid.appendChild(card);
                });

                if (makeUploadedPrimaryCheckbox && makeUploadedPrimaryCheckbox.checked) {
                    const firstNew = allItems().find(el => el.dataset.itemType === 'new');
                    if (firstNew && grid.firstElementChild !== firstNew) {
                        grid.insertBefore(firstNew, grid.firstElementChild);
                    }
                }

                syncGalleryState();
                showStatus('New image(s) added — drag anywhere & click Save Changes', 'warn');
            }

            if (makeUploadedPrimaryCheckbox && grid) {
                makeUploadedPrimaryCheckbox.addEventListener('change', () => {
                    if (makeUploadedPrimaryCheckbox.checked) {
                        const firstNew = allItems().find(el => el.dataset.itemType === 'new');
                        if (firstNew && grid.firstElementChild !== firstNew) {
                            grid.insertBefore(firstNew, grid.firstElementChild);
                            syncGalleryState();
                            showStatus('First new image moved to #1 — click Save Changes', 'warn');
                        }
                    }
                });
            }

            if (grid) {
                grid.addEventListener('dragstart', e => {
                    const item = e.target.closest('.nb-gallery-item');
                    if (!item || e.target.closest('button, input, label')) {
                        e.preventDefault();
                        return;
                    }
                    dragItem = item;
                    item.classList.add('is-dragging');
                    e.dataTransfer.effectAllowed = 'move';
                    e.dataTransfer.setData('text/plain', 'nb-gallery-item');
                });

                grid.addEventListener('dragend', () => {
                    if (dragItem) dragItem.classList.remove('is-dragging');
                    grid.querySelectorAll('.is-drop-target').forEach(el => el.classList.remove('is-drop-target'));
                    dragItem = null;
                });

                grid.addEventListener('dragover', e => {
                    if (!dragItem) return;
                    e.preventDefault();
                    e.dataTransfer.dropEffect = 'move';
                    const target = e.target.closest('.nb-gallery-item');
                    grid.querySelectorAll('.is-drop-target').forEach(el => el.classList.remove('is-drop-target'));
                    if (target && target !== dragItem) {
                        target.classList.add('is-drop-target');
                    }
                });

                grid.addEventListener('drop', e => {
                    if (!dragItem) return;
                    e.preventDefault();
                    const target = e.target.closest('.nb-gallery-item');
                    grid.querySelectorAll('.is-drop-target').forEach(el => el.classList.remove('is-drop-target'));
                    if (!target || target === dragItem) return;

                    const items = allItems();
                    const dragIdx = items.indexOf(dragItem);
                    const targetIdx = items.indexOf(target);
                    if (dragIdx < targetIdx) {
                        grid.insertBefore(dragItem, target.nextSibling);
                    } else {
                        grid.insertBefore(dragItem, target);
                    }
                    handleOrderChanged();
                });

                grid.addEventListener('click', async e => {
                    const moveBtn = e.target.closest('[data-move]');
                    if (moveBtn) {
                        e.preventDefault();
                        const item = moveBtn.closest('.nb-gallery-item');
                        if (!item) return;
                        if (moveBtn.dataset.move === 'prev' && item.previousElementSibling) {
                            grid.insertBefore(item, item.previousElementSibling);
                            handleOrderChanged();
                        } else if (moveBtn.dataset.move === 'next' && item.nextElementSibling) {
                            grid.insertBefore(item.nextElementSibling, item);
                            handleOrderChanged();
                        }
                        return;
                    }

                    const removeBtn = e.target.closest('[data-remove-item]');
                    if (removeBtn) {
                        e.preventDefault();
                        const item = removeBtn.closest('.nb-gallery-item');
                        if (!item) return;

                        if (item.dataset.itemType === 'new') {
                            const file = fileByCard.get(item);
                            if (file && fileUrlMap.has(file)) {
                                URL.revokeObjectURL(fileUrlMap.get(file));
                                fileUrlMap.delete(file);
                            }
                            item.remove();
                            syncGalleryState();
                            showStatus(hasNewItems() ? 'Unsaved order — click Save Changes' : 'Pending upload removed', hasNewItems() ? 'warn' : 'ok');
                            return;
                        }

                        const deleteUrl = item.dataset.deleteUrl;
                        if (!deleteUrl) return;
                        if (!confirm('Remove this image permanently?')) return;

                        removeBtn.disabled = true;
                        try {
                            const res = await fetch(deleteUrl, {
                                method: 'DELETE',
                                credentials: 'same-origin',
                                headers: {
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': csrf,
                                },
                            });
                            if (!res.ok) throw new Error('Delete failed');
                            item.remove();
                            syncGalleryState();
                            showStatus('Image removed', 'ok');
                        } catch (_) {
                            removeBtn.disabled = false;
                            showStatus('Could not remove image', 'error');
                        }
                    }
                });

                grid.addEventListener('change', e => {
                    const radio = e.target.closest('[data-primary-radio]');
                    if (!radio) return;
                    const item = radio.closest('.nb-gallery-item');
                    if (item && grid.firstElementChild !== item) {
                        grid.insertBefore(item, grid.firstElementChild);
                    }
                    handleOrderChanged();
                });

                syncGalleryState();
            }

            if (dropZone && fileInput) {
                dropZone.addEventListener('click', e => {
                    if (e.target === fileInput) return;
                    fileInput.click();
                });
                dropZone.addEventListener('keydown', e => {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        fileInput.click();
                    }
                });

                ['dragenter', 'dragover', 'dragleave', 'drop'].forEach(evt => {
                    dropZone.addEventListener(evt, e => {
                        e.preventDefault();
                        e.stopPropagation();
                    });
                });
                ['dragenter', 'dragover'].forEach(evt => {
                    dropZone.addEventListener(evt, () => dropZone.classList.add('border-primary'));
                });
                ['dragleave', 'drop'].forEach(evt => {
                    dropZone.addEventListener(evt, () => dropZone.classList.remove('border-primary'));
                });
                dropZone.addEventListener('drop', e => {
                    appendFiles(e.dataTransfer.files);
                });

                fileInput.addEventListener('change', () => {
                    // Snapshot freshly selected files before syncGalleryState replaces input.files.
                    const picked = Array.from(fileInput.files || []);
                    appendFiles(picked);
                });
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('[data-nb-gallery]').forEach(initNbGallery);
        });
    })();
</script>
