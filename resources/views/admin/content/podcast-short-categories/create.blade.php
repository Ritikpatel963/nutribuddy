@extends('layouts.admin')

@php
    $title = 'Add Short Category';
    $subTitle = 'Content / Podcast Shorts / Categories / Create';
    $formAction = route('admin.podcast-short-categories.store');
    $submitLabel = 'Create Category';
@endphp

@section('content')
    @include('admin.content.podcast-short-categories._form')
@endsection
