@php
    /** @var \App\Models\Product|null $product */
    $galleryProduct = $product ?? null;
    $galleryTitle = $title ?? 'Product Gallery';
    $gallerySubtitle = $subtitle ?? 'Drag images to reorder. The #1 image is shown first as the primary gallery image.';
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

        @if ($galleryProduct)
            <div class="mt-20 {{ $existingImages->isEmpty() ? 'd-none' : '' }}" data-existing-section>
                <div class="d-flex align-items-center justify-content-between mb-10 flex-wrap gap-2">
                    <span class="text-xs fw-bold text-uppercase text-secondary">Saved Images <span class="text-muted fw-normal">(drag cards or use arrows to reorder)</span></span>
                    <span class="text-xs text-muted" data-existing-count>{{ $existingImages->count() }} image(s)</span>
                </div>
                <div id="existingImages" class="row g-3" data-existing-grid>
                    @foreach ($existingImages as $idx => $img)
                        @php
                            $galleryImgUrl = \App\Models\Product::resolveImageUrl($img->image_path);
                        @endphp
                        <div class="col-6 col-sm-4 col-md-3 col-lg-2 nb-gallery-item"
                            draggable="true"
                            data-image-id="{{ $img->id }}"
                            data-delete-url="{{ route('admin.ecommerce.products.images.destroy', $img) }}">
                            <input type="hidden" name="image_order[]" value="{{ $img->id }}">
                            <div class="nb-gallery-tile radius-12 overflow-hidden border bg-white h-100 d-flex flex-column position-relative">
                                <span class="nb-gallery-order badge {{ $idx === 0 ? 'bg-primary-600 text-white' : 'bg-dark bg-opacity-75 text-white' }}" data-order-badge>
                                    {{ $idx === 0 ? '#1 · Primary' : '#' . ($idx + 1) }}
                                </span>
                                <span class="nb-gallery-grip" title="Drag to reorder" aria-hidden="true">⋮⋮</span>
                                <button type="button" class="nb-gallery-remove" data-remove-existing aria-label="Remove image" title="Remove image">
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
                                        <input type="radio" name="primary_image_id" value="{{ $img->id }}" {{ $img->is_primary ? 'checked' : '' }}>
                                        <span data-primary-label>{{ $img->is_primary ? 'Primary' : 'Main' }}</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="mt-20 d-none" data-preview-section>
            <div class="d-flex align-items-center justify-content-between mb-10 flex-wrap gap-2">
                <span class="text-xs fw-bold text-uppercase text-primary-600">New Uploads Ready to Save <span class="text-muted fw-normal">(drag to reorder before saving)</span></span>
                <span class="text-xs text-muted" data-preview-count></span>
            </div>
            <div id="imagePreview" class="row g-3" data-preview-grid></div>
        </div>
    </div>
</div>

<style>
    .nb-gallery-card .nb-gallery-tile {
        transition: transform 0.14s ease, box-shadow 0.14s ease, border-color 0.14s ease;
        box-shadow: 0 2px 6px rgba(15, 23, 42, 0.05);
    }
    .nb-gallery-card .nb-gallery-item {
        cursor: grab;
    }
    .nb-gallery-card .nb-gallery-item.is-dragging {
        opacity: 0.45;
        cursor: grabbing;
    }
    .nb-gallery-card .nb-gallery-item.is-drop-target .nb-gallery-tile {
        border-color: #10b981 !important;
        box-shadow: 0 0 0 3px rgba(16, 185, 129, 0.28);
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
            const existingSection = root.querySelector('[data-existing-section]');
            const existingGrid = root.querySelector('[data-existing-grid]');
            const existingCount = root.querySelector('[data-existing-count]');
            const previewSection = root.querySelector('[data-preview-section]');
            const previewGrid = root.querySelector('[data-preview-grid]');
            const previewCount = root.querySelector('[data-preview-count]');

            let statusTimer = null;
            function showStatus(text, isError) {
                if (!statusBadge) return;
                if (statusTimer) clearTimeout(statusTimer);
                statusBadge.textContent = text;
                statusBadge.className = 'badge px-2 py-1 text-xs ' + (isError ? 'bg-danger-100 text-danger-600' : 'bg-success-100 text-success-600');
                statusTimer = setTimeout(() => {
                    statusBadge.classList.add('d-none');
                }, 2600);
            }

            // ── EXISTING GALLERY: drag reorder, arrows, primary radio, AJAX remove ──
            if (existingGrid) {
                let dragItem = null;

                function refreshExistingBadges() {
                    const items = Array.from(existingGrid.querySelectorAll('.nb-gallery-item'));
                    items.forEach((item, idx) => {
                        const badge = item.querySelector('[data-order-badge]');
                        if (badge) {
                            badge.textContent = idx === 0 ? '#1 · Primary' : '#' + (idx + 1);
                            badge.className = 'nb-gallery-order badge ' + (idx === 0 ? 'bg-primary-600 text-white' : 'bg-dark bg-opacity-75 text-white');
                        }
                        const radio = item.querySelector('input[name="primary_image_id"]');
                        const label = item.querySelector('[data-primary-label]');
                        if (radio) radio.checked = idx === 0;
                        if (label) label.textContent = idx === 0 ? 'Primary' : 'Main';

                        const prevBtn = item.querySelector('[data-move="prev"]');
                        const nextBtn = item.querySelector('[data-move="next"]');
                        if (prevBtn) prevBtn.disabled = idx === 0;
                        if (nextBtn) nextBtn.disabled = idx === items.length - 1;
                    });
                    if (existingCount) existingCount.textContent = items.length + ' image(s)';
                    if (existingSection) existingSection.classList.toggle('d-none', items.length === 0);
                }

                async function persistExistingOrder() {
                    const items = Array.from(existingGrid.querySelectorAll('.nb-gallery-item'));
                    const imageIds = items.map(el => parseInt(el.dataset.imageId, 10)).filter(Boolean);
                    refreshExistingBadges();

                    if (!reorderUrl || imageIds.length === 0) return;

                    showStatus('Saving order...', false);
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
                        showStatus('Order saved', false);
                    } catch (_) {
                        showStatus('Save failed — click Save Changes', true);
                    }
                }

                existingGrid.addEventListener('dragstart', e => {
                    const item = e.target.closest('.nb-gallery-item');
                    if (!item || e.target.closest('button, input, label')) {
                        e.preventDefault();
                        return;
                    }
                    dragItem = item;
                    item.classList.add('is-dragging');
                    e.dataTransfer.effectAllowed = 'move';
                    e.dataTransfer.setData('text/plain', item.dataset.imageId || '');
                });

                existingGrid.addEventListener('dragend', () => {
                    if (dragItem) dragItem.classList.remove('is-dragging');
                    existingGrid.querySelectorAll('.is-drop-target').forEach(el => el.classList.remove('is-drop-target'));
                    dragItem = null;
                });

                existingGrid.addEventListener('dragover', e => {
                    if (!dragItem) return;
                    e.preventDefault();
                    e.dataTransfer.dropEffect = 'move';
                    const target = e.target.closest('.nb-gallery-item');
                    existingGrid.querySelectorAll('.is-drop-target').forEach(el => el.classList.remove('is-drop-target'));
                    if (target && target !== dragItem) {
                        target.classList.add('is-drop-target');
                    }
                });

                existingGrid.addEventListener('drop', e => {
                    if (!dragItem) return;
                    e.preventDefault();
                    const target = e.target.closest('.nb-gallery-item');
                    existingGrid.querySelectorAll('.is-drop-target').forEach(el => el.classList.remove('is-drop-target'));
                    if (!target || target === dragItem) return;

                    const items = Array.from(existingGrid.querySelectorAll('.nb-gallery-item'));
                    const dragIdx = items.indexOf(dragItem);
                    const targetIdx = items.indexOf(target);
                    if (dragIdx < targetIdx) {
                        existingGrid.insertBefore(dragItem, target.nextSibling);
                    } else {
                        existingGrid.insertBefore(dragItem, target);
                    }
                    persistExistingOrder();
                });

                existingGrid.addEventListener('click', async e => {
                    const moveBtn = e.target.closest('[data-move]');
                    if (moveBtn) {
                        e.preventDefault();
                        const item = moveBtn.closest('.nb-gallery-item');
                        if (!item) return;
                        if (moveBtn.dataset.move === 'prev' && item.previousElementSibling) {
                            existingGrid.insertBefore(item, item.previousElementSibling);
                            persistExistingOrder();
                        } else if (moveBtn.dataset.move === 'next' && item.nextElementSibling) {
                            existingGrid.insertBefore(item.nextElementSibling, item);
                            persistExistingOrder();
                        }
                        return;
                    }

                    const removeBtn = e.target.closest('[data-remove-existing]');
                    if (removeBtn) {
                        e.preventDefault();
                        const item = removeBtn.closest('.nb-gallery-item');
                        const deleteUrl = item?.dataset.deleteUrl;
                        if (!item || !deleteUrl) return;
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
                            refreshExistingBadges();
                            showStatus('Image removed', false);
                        } catch (_) {
                            removeBtn.disabled = false;
                            showStatus('Could not remove image', true);
                        }
                    }
                });

                existingGrid.addEventListener('change', e => {
                    const radio = e.target.closest('input[name="primary_image_id"]');
                    if (!radio) return;
                    const item = radio.closest('.nb-gallery-item');
                    if (item && existingGrid.firstElementChild !== item) {
                        existingGrid.insertBefore(item, existingGrid.firstElementChild);
                    }
                    persistExistingOrder();
                });

                refreshExistingBadges();
            }

            // ── NEW UPLOADS: cumulative picker, drag-reorderable previews, individual remove ──
            let selectedFiles = [];
            let previewObjectUrls = [];
            let dragPreviewIdx = null;

            function syncInputFiles() {
                if (!fileInput) return;
                const dt = new DataTransfer();
                selectedFiles.forEach(file => dt.items.add(file));
                fileInput.files = dt.files;
            }

            function revokePreviewUrls() {
                previewObjectUrls.forEach(url => URL.revokeObjectURL(url));
                previewObjectUrls = [];
            }

            function renderPreviews() {
                if (!previewGrid || !previewSection) return;
                revokePreviewUrls();
                previewGrid.innerHTML = '';

                if (previewCount) previewCount.textContent = selectedFiles.length + ' selected';
                previewSection.classList.toggle('d-none', selectedFiles.length === 0);

                selectedFiles.forEach((file, idx) => {
                    const objUrl = URL.createObjectURL(file);
                    previewObjectUrls.push(objUrl);

                    const col = document.createElement('div');
                    col.className = 'col-6 col-sm-4 col-md-3 col-lg-2 nb-gallery-item';
                    col.draggable = true;
                    col.dataset.previewIndex = String(idx);

                    const tile = document.createElement('div');
                    tile.className = 'nb-gallery-tile radius-12 overflow-hidden border bg-white h-100 d-flex flex-column position-relative';

                    const badge = document.createElement('span');
                    badge.className = 'nb-gallery-order badge ' + (idx === 0 ? 'bg-primary-600 text-white' : 'bg-dark bg-opacity-75 text-white');
                    badge.textContent = existingGrid && existingGrid.children.length > 0
                        ? 'New #' + (idx + 1)
                        : (idx === 0 ? '#1 · Primary' : '#' + (idx + 1));

                    const grip = document.createElement('span');
                    grip.className = 'nb-gallery-grip';
                    grip.setAttribute('aria-hidden', 'true');
                    grip.textContent = '⋮⋮';

                    const removeBtn = document.createElement('button');
                    removeBtn.type = 'button';
                    removeBtn.className = 'nb-gallery-remove';
                    removeBtn.setAttribute('aria-label', 'Remove selected image');
                    removeBtn.innerHTML = '&times;';
                    removeBtn.addEventListener('click', e => {
                        e.stopPropagation();
                        selectedFiles.splice(idx, 1);
                        syncInputFiles();
                        renderPreviews();
                    });

                    const img = document.createElement('img');
                    img.src = objUrl;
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
                    prevBtn.innerHTML = '&larr;';
                    prevBtn.disabled = idx === 0;
                    prevBtn.addEventListener('click', e => {
                        e.stopPropagation();
                        if (idx === 0) return;
                        [selectedFiles[idx - 1], selectedFiles[idx]] = [selectedFiles[idx], selectedFiles[idx - 1]];
                        syncInputFiles();
                        renderPreviews();
                    });

                    const nextBtn = document.createElement('button');
                    nextBtn.type = 'button';
                    nextBtn.className = 'nb-gallery-move';
                    nextBtn.innerHTML = '&rarr;';
                    nextBtn.disabled = idx === selectedFiles.length - 1;
                    nextBtn.addEventListener('click', e => {
                        e.stopPropagation();
                        if (idx >= selectedFiles.length - 1) return;
                        [selectedFiles[idx], selectedFiles[idx + 1]] = [selectedFiles[idx + 1], selectedFiles[idx]];
                        syncInputFiles();
                        renderPreviews();
                    });

                    arrows.append(prevBtn, nextBtn);

                    const nameEl = document.createElement('span');
                    nameEl.className = 'text-xs text-muted text-truncate';
                    nameEl.title = file.name;
                    nameEl.textContent = file.name;

                    footer.append(arrows, nameEl);
                    tile.append(badge, grip, removeBtn, img, footer);
                    col.appendChild(tile);

                    col.addEventListener('dragstart', e => {
                        if (e.target.closest('button')) {
                            e.preventDefault();
                            return;
                        }
                        dragPreviewIdx = idx;
                        col.classList.add('is-dragging');
                        e.dataTransfer.effectAllowed = 'move';
                    });
                    col.addEventListener('dragend', () => {
                        col.classList.remove('is-dragging');
                        previewGrid.querySelectorAll('.is-drop-target').forEach(el => el.classList.remove('is-drop-target'));
                        dragPreviewIdx = null;
                    });
                    col.addEventListener('dragover', e => {
                        if (dragPreviewIdx === null || dragPreviewIdx === idx) return;
                        e.preventDefault();
                        previewGrid.querySelectorAll('.is-drop-target').forEach(el => el.classList.remove('is-drop-target'));
                        col.classList.add('is-drop-target');
                    });
                    col.addEventListener('drop', e => {
                        if (dragPreviewIdx === null || dragPreviewIdx === idx) return;
                        e.preventDefault();
                        const [moved] = selectedFiles.splice(dragPreviewIdx, 1);
                        selectedFiles.splice(idx, 0, moved);
                        dragPreviewIdx = null;
                        syncInputFiles();
                        renderPreviews();
                    });

                    previewGrid.appendChild(col);
                });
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
                    const dropped = Array.from(e.dataTransfer.files).filter(f => f.type.startsWith('image/'));
                    if (dropped.length) {
                        selectedFiles = [...selectedFiles, ...dropped];
                        syncInputFiles();
                        renderPreviews();
                    }
                });

                fileInput.addEventListener('change', () => {
                    const picked = Array.from(fileInput.files).filter(f => f.type.startsWith('image/'));
                    if (picked.length) {
                        selectedFiles = [...selectedFiles, ...picked];
                        syncInputFiles();
                        renderPreviews();
                    }
                });
            }
        }

        document.addEventListener('DOMContentLoaded', () => {
            document.querySelectorAll('[data-nb-gallery]').forEach(initNbGallery);
        });
    })();
</script>
