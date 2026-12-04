@extends('layouts.admin')

@php
    $title = 'Podcasts';
    $subTitle = 'Content / Podcasts';
@endphp

@section('content')
    @include('admin.partials.messages')

    <div class="card basic-data-table border-0 radius-12 mb-24">
        <div class="card-header bg-base border-bottom d-flex align-items-center justify-content-between py-16 px-24">
            <h5 class="card-title mb-0">Podcast Episodes</h5>
            <a href="{{ route('admin.podcasts.create') }}" class="btn btn-sm btn-primary-600">Add Episode</a>
        </div>
        <div class="card-body p-24">
            <div class="table-responsive">
                <table class="table bordered-table mb-0">
                    <thead>
                        <tr>
                            <th>Video</th>
                            <th>Title</th>
                            <th>Tags</th>
                            <th>Expert</th>
                            <th>Status</th>
                            <th>Order</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($episodes as $episode)
                            <tr>
                                <td>
                                    @if ($episode->youtube_id)
                                        <img src="https://img.youtube.com/vi/{{ $episode->youtube_id }}/mqdefault.jpg"
                                            @if ($episode->title) alt="{{ $episode->title }}" @endif
                                            class="w-80-px h-48-px radius-8 border object-fit-cover">
                                    @endif
                                </td>
                                <td>{{ $episode->title }}</td>
                                <td>
                                    @if ($episode->tag_list)
                                        <div class="d-flex flex-wrap gap-1">
                                            @foreach ($episode->tag_list as $tag)
                                                <span class="badge bg-primary-100 text-primary-600">{{ $tag }}</span>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    @if ($episode->expert_name || $episode->expert_designation)
                                        {{ $episode->expert_name }}
                                        @if ($episode->expert_name && $episode->expert_designation)<br>@endif
                                        <small class="text-secondary">{{ $episode->expert_designation }}</small>
                                    @endif
                                </td>
                                <td>
                                    @if ($episode->status)
                                        <span class="badge bg-success-100 text-success-600">Active</span>
                                    @else
                                        <span class="badge bg-danger-100 text-danger-600">Inactive</span>
                                    @endif
                                </td>
                                <td>{{ $episode->sort_order }}</td>
                                <td class="text-end">
                                    <div class="d-flex justify-content-end gap-2">
                                        <a href="{{ route('admin.podcasts.edit', $episode) }}" class="btn btn-sm btn-outline-success-600">Edit</a>
                                        <form method="POST" action="{{ route('admin.podcasts.destroy', $episode) }}" class="d-inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger-600">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-secondary py-32">No podcast episodes found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($episodes->hasPages())
                <div class="mt-24">{{ $episodes->links() }}</div>
            @endif
        </div>
    </div>
@endsection
