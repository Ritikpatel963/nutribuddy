@extends('layouts.admin')

@php
    $title = 'Short Categories';
    $subTitle = 'Content / Podcast Shorts / Categories';
@endphp

@section('content')
    @include('admin.partials.messages')

    <div class="card basic-data-table border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2 py-16 px-24">
            <h5 class="card-title mb-0">Podcast Short Categories</h5>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('admin.podcast-shorts.index') }}" class="btn btn-sm btn-outline-primary-600">
                    Podcast Shorts
                </a>
                <a href="{{ route('admin.podcast-short-categories.create') }}" class="btn btn-sm btn-primary-600">
                    Add Category
                </a>
            </div>
        </div>
        <div class="card-body p-24">
            <div class="table-responsive">
                <table class="table bordered-table mb-0">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Slug</th>
                            <th>Icon</th>
                            <th>Shorts</th>
                            <th>Status</th>
                            <th>Order</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($categories as $category)
                            <tr>
                                <td class="fw-semibold">{{ $category->name }}</td>
                                <td><code>{{ $category->slug }}</code></td>
                                <td>{{ \App\Models\PodcastShortCategory::ICON_LABELS[$category->icon_key] ?? ucfirst((string) $category->icon_key) }}</td>
                                <td><span class="badge bg-primary-100 text-primary-600">{{ $category->shorts_count }}</span></td>
                                <td>
                                    @if ($category->status)
                                        <span class="badge bg-success-100 text-success-600">Active</span>
                                    @else
                                        <span class="badge bg-danger-100 text-danger-600">Inactive</span>
                                    @endif
                                </td>
                                <td>{{ $category->sort_order }}</td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2">
                                        <a href="{{ route('admin.podcast-short-categories.edit', $category) }}" class="btn btn-sm btn-outline-success-600">Edit</a>
                                        <form method="POST" action="{{ route('admin.podcast-short-categories.destroy', $category) }}" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger-600">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-secondary py-32">No short categories found. Add your first category to organize Podcast Shorts.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($categories->hasPages())
                <div class="mt-24">{{ $categories->links() }}</div>
            @endif
        </div>
    </div>
@endsection
