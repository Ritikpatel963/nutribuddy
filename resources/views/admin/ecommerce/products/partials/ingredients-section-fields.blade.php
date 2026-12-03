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
        <p class="text-secondary-light mb-0 mt-1">Choose the ingredients shown on this product detail page and manage the section copy.</p>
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

        <label class="form-label fw-bold">Product Ingredients</label>
        <small class="d-block text-secondary mb-3">Only active ingredients are available. The selected ingredients appear on this product detail page.</small>
        <div class="border rounded-3 p-3 d-flex flex-column gap-2" style="max-height:280px;overflow-y:auto;">
            @forelse (($availableIngredients ?? collect()) as $ingredient)
                <label class="form-check d-flex align-items-start gap-2 m-0">
                    <input class="form-check-input m-0 mt-1" type="checkbox" name="ingredient_ids[]" value="{{ $ingredient->id }}" {{ in_array($ingredient->id, $selectedIngredientIds, true) ? 'checked' : '' }}>
                    <span class="form-check-label">
                        <span class="fw-semibold">{{ $ingredient->main_heading }}</span>
                        <small class="d-block text-secondary">{{ $ingredient->category?->name ?? 'Uncategorized' }}{{ $ingredient->short_heading ? ' · ' . $ingredient->short_heading : '' }}</small>
                    </span>
                </label>
            @empty
                <span class="text-secondary">Create an active ingredient first.</span>
            @endforelse
        </div>
    </div>
</div>
