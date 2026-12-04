@extends('layouts.admin')

@php
    $title = 'Podcast Shorts';
    $subTitle = 'Content / Podcast Shorts';
@endphp

@section('content')
    @include('admin.partials.messages')

    <div class="card basic-data-table border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom d-flex flex-wrap align-items-center justify-content-between gap-2 py-16 px-24">
            <h5 class="card-title mb-0">Podcast Shorts</h5>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a href="{{ route('admin.podcast-short-categories.index') }}" class="btn btn-sm btn-outline-primary-600">
                    Manage Categories
                </a>
                <a href="{{ route('admin.podcast-shorts.create') }}" class="btn btn-sm btn-primary-600">
                    Add Short
                </a>
            </div>
        </div>
        <div class="card-body p-24">
            <div class="table-responsive">
                <table class="table bordered-table mb-0">
                    <thead>
                        <tr>
                            <th>Video</th>
                            <th>Title</th>
                            <th>Categories</th>
                            <th>Status</th>
                            <th>Order</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($shorts as $short)
                            <tr>
                                <td>
                                    @if ($short->youtube_id)
                                        <img src="https://img.youtube.com/vi/{{ $short->youtube_id }}/mqdefault.jpg"
                                            alt="{{ $short->title ?: 'Podcast short' }}"
                                            class="w-48-px h-80-px radius-8 border object-fit-cover">
                                    @endif
                                </td>
                                <td>{{ $short->title ?: 'Untitled Short' }}</td>
                                <td>
                                    @if ($short->categories->isNotEmpty())
                                        <div class="d-flex flex-wrap gap-1">
                                            @foreach ($short->categories as $category)
                                                <span class="badge bg-primary-100 text-primary-600">{{ $category->name }}</span>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="text-secondary small">Uncategorized</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($short->status)
                                        <span class="badge bg-success-100 text-success-600">Active</span>
                                    @else
                                        <span class="badge bg-danger-100 text-danger-600">Inactive</span>
                                    @endif
                                </td>
                                <td>{{ $short->sort_order }}</td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2">
                                        <a href="{{ route('admin.podcast-shorts.edit', $short) }}" class="btn btn-sm btn-outline-success-600">Edit</a>
                                        <form method="POST" action="{{ route('admin.podcast-shorts.destroy', $short) }}" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger-600">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-secondary py-32">No podcast shorts found. Add categories first or create your first short.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($shorts->hasPages())
                <div class="mt-24">{{ $shorts->links() }}</div>
            @endif
        </div>
    </div>
@endsection
