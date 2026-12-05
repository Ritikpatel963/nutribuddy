@extends('layouts.admin')

@php
    $title = 'Add Podcast Short';
    $subTitle = 'Content / Podcast Shorts / Create';
    $formAction = route('admin.podcast-shorts.store');
    $submitLabel = 'Create Short';
@endphp

@section('content')
    @include('admin.partials.messages')
    @include('admin.content.podcast-shorts._form')
@endsection
