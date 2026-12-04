@php
    $isEdit = isset($podcast);
@endphp

<form method="POST" action="{{ $formAction }}" enctype="multipart/form-data">
    @csrf
    @if ($isEdit)
        @method('PUT')
    @endif

    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24">
            <h5 class="card-title mb-0">Video</h5>
        </div>
        <div class="card-body p-24">
            <label class="form-label">YouTube URL</label>
            <input type="url" name="youtube_url" class="form-control" value="{{ old('youtube_url', $isEdit ? $podcast->youtube_url : '') }}">
            <small class="text-secondary d-block mt-1">Supported formats: youtube.com/watch, youtu.be, youtube.com/embed, /shorts, and /live.</small>
            @error('youtube_url')<span class="text-danger small d-block">{{ $message }}</span>@enderror
        </div>
    </div>

    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24">
            <h5 class="card-title mb-0">Content</h5>
        </div>
        <div class="card-body p-24">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Tags</label>
                    <input type="text" name="tags" class="form-control" value="{{ old('tags', $isEdit ? $podcast->tags : '') }}">
                    <small class="text-secondary">Separate with commas.</small>
                    @error('tags')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">Title</label>
                    <input type="text" name="title" class="form-control" value="{{ old('title', $isEdit ? $podcast->title : '') }}">
                    @error('title')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
                <div class="col-12">
                    <label class="form-label">Description</label>
                    <textarea name="description" class="form-control" rows="4">{{ old('description', $isEdit ? $podcast->description : '') }}</textarea>
                    @error('description')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24">
            <h5 class="card-title mb-0">Expert</h5>
        </div>
        <div class="card-body p-24">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Name</label>
                    <input type="text" name="expert_name" class="form-control" value="{{ old('expert_name', $isEdit ? $podcast->expert_name : '') }}">
                    @error('expert_name')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">Designation</label>
                    <input type="text" name="expert_designation" class="form-control" value="{{ old('expert_designation', $isEdit ? $podcast->expert_designation : '') }}">
                    @error('expert_designation')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">Image</label>
                    <input type="file" name="expert_image" class="form-control" accept="image/jpeg,image/png,image/webp">
                    @if ($isEdit && $podcast->expert_image_url)
                        <div class="mt-12">
                            <img src="{{ $podcast->expert_image_url }}" alt="{{ $podcast->expert_name }}" class="w-80-px h-80-px radius-8 border object-fit-cover">
                        </div>
                        <label class="form-check mt-2">
                            <input type="checkbox" name="remove_current_image" value="1" class="form-check-input">
                            <span class="form-check-label">Remove current image</span>
                        </label>
                    @endif
                    @error('expert_image')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom py-16 px-24">
            <h5 class="card-title mb-0">Host</h5>
        </div>
        <div class="card-body p-24">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Label</label>
                    <input type="text" name="host_label" class="form-control" value="{{ old('host_label', $isEdit ? $podcast->host_label : 'Hosted by') }}">
                    @error('host_label')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label">Name</label>
                    <input type="text" name="host_name" class="form-control" value="{{ old('host_name', $isEdit ? $podcast->host_name : '') }}">
                    @error('host_name')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
            </div>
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
                    <input type="number" name="sort_order" class="form-control" value="{{ old('sort_order', $isEdit ? $podcast->sort_order : 0) }}">
                    @error('sort_order')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
                <div class="col-md-4">
                    <input type="hidden" name="status" value="0">
                    <label class="form-check form-switch d-flex align-items-center gap-2 p-0 mb-2">
                        <input type="checkbox" name="status" value="1" class="form-check-input m-0" {{ old('status', $isEdit ? $podcast->status : true) ? 'checked' : '' }}>
                        <span class="form-check-label">Active</span>
                    </label>
                    @error('status')<span class="text-danger small d-block">{{ $message }}</span>@enderror
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 radius-12 mb-24">
        <div class="card-body p-24 text-end">
            <a href="{{ route('admin.podcasts.index') }}" class="btn btn-light px-32 me-2">Cancel</a>
            <button type="submit" class="btn btn-primary-600 px-32">{{ $submitLabel }}</button>
        </div>
    </div>
</form>
