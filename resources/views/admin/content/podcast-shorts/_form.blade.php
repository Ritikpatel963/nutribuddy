@php
    $isEdit = isset($short);
    $selectedIds = collect(old('category_ids', $selectedCategoryIds ?? []))->map(fn ($id) => (int) $id)->all();
@endphp

<form method="POST" action="{{ $formAction }}">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24">
            <h5 class="card-title mb-0">Short Video</h5>
        </div>
        <div class="card-body p-24">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">YouTube URL <span class="text-danger">*</span></label>
                    <input type="url" name="youtube_url" class="form-control" required
                        placeholder="https://www.youtube.com/shorts/..."
                        value="{{ old('youtube_url', $isEdit ? $short->youtube_url : '') }}">
                    <small class="text-secondary d-block mt-1">Supports youtube.com/shorts, youtube.com/watch, youtu.be, /embed, and /live URLs.</small>
                    @error('youtube_url')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">Title</label>
                    <input type="text" name="title" class="form-control"
                        placeholder="e.g. Decoding Packaged Food Labels"
                        value="{{ old('title', $isEdit ? $short->title : '') }}">
                    @error('title')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2 py-16 px-24">
            <h5 class="card-title mb-0">Categories</h5>
            <a href="{{ route('admin.podcast-short-categories.create') }}" class="btn btn-sm btn-outline-primary-600">+ Add New Category</a>
        </div>
        <div class="card-body p-24">
            @if ($categories->isNotEmpty())
                <div class="row g-3">
                    @foreach ($categories as $category)
                        <div class="col-sm-6 col-md-4 col-lg-3">
                            <label class="border radius-8 p-12 d-flex align-items-center gap-2 cursor-pointer w-100 {{ $category->status ? '' : 'opacity-50' }}">
                                <input type="checkbox"
                                    name="category_ids[]"
                                    value="{{ $category->id }}"
                                    class="form-check-input m-0"
                                    @checked(in_array($category->id, $selectedIds, true))>
                                <span class="fw-medium">{{ $category->name }}</span>
                                @if (! $category->status)
                                    <span class="badge bg-danger-100 text-danger-600 ms-auto">Inactive</span>
                                @endif
                            </label>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="text-secondary mb-0">
                    No short categories yet.
                    <a href="{{ route('admin.podcast-short-categories.create') }}" class="text-primary-600 fw-semibold">Create a category</a>
                    so this short can be filtered in tabs on the Podcast page.
                </p>
            @endif
            @error('category_ids')<span class="text-danger small d-block mt-2">{{ $message }}</span>@enderror
            @error('category_ids.*')<span class="text-danger small d-block mt-1">{{ $message }}</span>@enderror
        </div>
    </div>

    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24">
            <h5 class="card-title mb-0">Settings</h5>
        </div>
        <div class="card-body p-24">
            <div class="row g-3 align-items-end">
                <div class="col-md-4">
                    <label class="form-label">Sort Order</label>
                    <input type="number" name="sort_order" class="form-control" value="{{ old('sort_order', $isEdit ? $short->sort_order : 0) }}">
                    @error('sort_order')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
                <div class="col-md-4">
                    <input type="hidden" name="status" value="0">
                    <label class="form-check form-switch d-flex align-items-center gap-2 p-0 mb-2">
                        <input type="checkbox" name="status" value="1" class="form-check-input m-0" {{ old('status', $isEdit ? $short->status : true) ? 'checked' : '' }}>
                        <span class="form-check-label">Active</span>
                    </label>
                    @error('status')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex align-items-center justify-content-end gap-2">
        <a href="{{ route('admin.podcast-shorts.index') }}" class="btn btn-light px-32">Cancel</a>
        <button type="submit" class="btn btn-primary-600 px-32">{{ $submitLabel }}</button>
    </div>
</form>
