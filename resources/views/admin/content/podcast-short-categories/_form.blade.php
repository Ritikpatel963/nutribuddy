@php
    $isEdit = isset($category);
    $selectedIcon = old('icon_key', $isEdit ? $category->icon_key : 'play');
@endphp

<form method="POST" action="{{ $formAction }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24">
            <h5 class="card-title mb-0">Category Details</h5>
        </div>
        <div class="card-body p-24">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Category Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" required
                        placeholder="e.g. Immunity, Brain & Learning"
                        value="{{ old('name', $isEdit ? $category->name : '') }}">
                    @error('name')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">Slug (Optional)</label>
                    <input type="text" name="slug" class="form-control"
                        placeholder="Auto-generated from name if left blank"
                        value="{{ old('slug', $isEdit ? $category->slug : '') }}">
                    <small class="text-secondary">Letters, numbers, dashes, and underscores only.</small>
                    @error('slug')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label">Tab Icon</label>
                    <select name="icon_key" class="form-select">
                        @foreach ($iconOptions as $iconKey => $iconLabel)
                            <option value="{{ $iconKey }}" @selected($selectedIcon === $iconKey)>{{ $iconLabel }}</option>
                        @endforeach
                    </select>
                    @error('icon_key')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label">Sort Order</label>
                    <input type="number" name="sort_order" class="form-control" value="{{ old('sort_order', $isEdit ? $category->sort_order : 0) }}">
                    @error('sort_order')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
                <div class="col-md-4 d-flex align-items-end">
                    <div>
                        <input type="hidden" name="status" value="0">
                        <label class="form-check form-switch d-flex align-items-center gap-2 p-0 mb-2">
                            <input type="checkbox" name="status" value="1" class="form-check-input m-0" {{ old('status', $isEdit ? $category->status : true) ? 'checked' : '' }}>
                            <span class="form-check-label">Active</span>
                        </label>
                        @error('status')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex align-items-center justify-content-end gap-2">
        <a href="{{ route('admin.podcast-short-categories.index') }}" class="btn btn-light px-32">Cancel</a>
        <button type="submit" class="btn btn-primary-600 px-32">{{ $submitLabel }}</button>
    </div>
</form>
