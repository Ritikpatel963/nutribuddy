@extends('layouts.admin')

@php
    $title = 'Edit Short Category';
    $subTitle = 'Content / Podcast Shorts / Categories / Edit';
    $formAction = route('admin.podcast-short-categories.update', $category);
    $submitLabel = 'Update Category';
@endphp

@section('content')
    @include('admin.partials.messages')
    @include('admin.content.podcast-short-categories._form', ['category' => $category])
@endsection
