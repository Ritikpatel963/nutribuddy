@php
    $ingredientProduct = $product ?? null;
    $selectedIngredientIds = collect(old('ingredient_ids', $ingredientProduct?->ingredients?->modelKeys() ?? []))
        ->map(fn ($id) => (int) $id)
        ->all();
    $ingredientSectionHeading = old('ingredients_heading', $ingredientProduct?->ingredients_heading ?? '');
    $ingredientSectionTitle = old('ingredients_title', $ingredientProduct?->ingredients_title ?? '');
    $ingredientSectionSubtitle = old('ingredients_subtitle', $ingredientProduct?->ingredients_subtitle ?? '');
@endphp

<div class="card border-0 radius-12 mb-24">
    <div class="card-header bg-base border-bottom py-16 px-24">
        <h5 class="card-title mb-0">Ingredient Transparency</h5>
    </div>
    <div class="card-body p-24">
        <input type="hidden" name="ingredient_ids_present" value="1">
        <div class="row g-3 mb-24">
            <div class="col-md-4">
                <label class="form-label fw-bold">Section Eyebrow</label>
                <input type="text" name="ingredients_heading" class="form-control" value="{{ $ingredientSectionHeading }}" maxlength="255" placeholder="Ingredient Transparency">
            </div>
            <div class="col-md-8">
                <label class="form-label fw-bold">Section Title</label>
                <input type="text" name="ingredients_title" class="form-control" value="{{ $ingredientSectionTitle }}" maxlength="500" placeholder="What's inside every gummy?">
            </div>
            <div class="col-12">
                <label class="form-label fw-bold">Section Subtitle</label>
                <textarea name="ingredients_subtitle" rows="2" class="form-control" maxlength="1000" placeholder="Explore our ingredients and what each one does.">{{ $ingredientSectionSubtitle }}</textarea>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-12">
            <div class="d-flex align-items-center gap-2">
                <label class="form-label fw-bold mb-0">Active Ingredients</label>
                <span class="badge bg-primary-50 text-primary-600 rounded-pill" id="selectedIngredientsBadge">
                    {{ count($selectedIngredientIds) }} selected
                </span>
            </div>
            <input type="text" id="ingredientQuickFilter" class="form-control form-control-sm" style="max-width: 240px;" placeholder="Filter ingredients...">
        </div>

        <style>
            .nb-ingredient-picker {
                max-height: 320px;
                overflow-y: auto;
                border: 1px solid #e2e8f0;
                border-radius: 12px;
                padding: 8px;
                background: #ffffff;
            }

            .nb-ingredient-option {
                display: flex;
                align-items: flex-start;
                gap: 12px;
                padding: 10px 12px;
                border-radius: 10px;
                cursor: pointer;
                margin: 0;
                transition: background-color 0.15s ease;
                border: 1px solid transparent;
            }

            .nb-ingredient-option + .nb-ingredient-option {
                margin-top: 4px;
            }

            .nb-ingredient-option:hover {
                background: #f8fafc;
            }

            .nb-ingredient-option.is-checked {
                background: #ecfdf5;
                border-color: #a7f3d0;
            }

            .nb-ingredient-option .form-check-input {
                margin: 3px 0 0 0;
                flex-shrink: 0;
            }

            .nb-ingredient-meta {
                display: block;
                font-size: 12px;
                line-height: 1.4;
                color: #64748b;
                margin-top: 2px;
            }
        </style>

        <div class="nb-ingredient-picker" id="ingredientPickerList">
            @forelse (($availableIngredients ?? collect()) as $ingredient)
                @php $isChecked = in_array($ingredient->id, $selectedIngredientIds, true); @endphp
                <label class="form-check nb-ingredient-option {{ $isChecked ? 'is-checked' : '' }}" data-ingredient-search="{{ strtolower($ingredient->main_heading . ' ' . ($ingredient->category?->name ?? '') . ' ' . ($ingredient->short_heading ?? '')) }}">
                    <input class="form-check-input ingredient-checkbox" type="checkbox" name="ingredient_ids[]" value="{{ $ingredient->id }}" {{ $isChecked ? 'checked' : '' }}>
                    <span class="min-w-0 flex-grow-1">
                        <span class="d-block fw-semibold text-dark" style="line-height: 1.35;">{{ $ingredient->main_heading }}</span>
                        <span class="nb-ingredient-meta">{{ $ingredient->category?->name ?? 'Uncategorized' }}{{ $ingredient->short_heading ? ' · ' . $ingredient->short_heading : '' }}</span>
                    </span>
                </label>
            @empty
                <div class="text-center py-4 text-secondary small">Create an active ingredient first.</div>
            @endforelse
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const picker = document.getElementById('ingredientPickerList');
    const filterInput = document.getElementById('ingredientQuickFilter');
    const badge = document.getElementById('selectedIngredientsBadge');
    if (!picker) return;

    function syncIngredientState() {
        let checked = 0;
        picker.querySelectorAll('.nb-ingredient-option').forEach((option) => {
            const box = option.querySelector('.ingredient-checkbox');
            const isChecked = !!(box && box.checked);
            option.classList.toggle('is-checked', isChecked);
            if (isChecked) checked++;
        });
        if (badge) {
            badge.textContent = `${checked} selected`;
        }
    }

    picker.addEventListener('change', function (e) {
        if (e.target.classList.contains('ingredient-checkbox')) {
            syncIngredientState();
        }
    });

    if (filterInput) {
        filterInput.addEventListener('input', function () {
            const q = this.value.trim().toLowerCase();
            picker.querySelectorAll('.nb-ingredient-option').forEach((option) => {
                const hay = option.dataset.ingredientSearch || '';
                option.style.display = !q || hay.includes(q) ? 'flex' : 'none';
            });
        });
    }
});
</script>
