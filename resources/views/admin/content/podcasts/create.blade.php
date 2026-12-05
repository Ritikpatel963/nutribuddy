@extends('layouts.admin')

@php
    $title = 'Add Podcast Episode';
    $subTitle = 'Content / Podcasts / Create';
    $formAction = route('admin.podcasts.store');
    $submitLabel = 'Create Episode';
@endphp

@section('content')
    @include('admin.partials.messages')
    @include('admin.content.podcasts._form')
@endsection
