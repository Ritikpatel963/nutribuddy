@extends('layouts.admin')

@php
    $title = 'Edit Podcast Episode';
    $subTitle = 'Content / Podcasts / Edit';
    $formAction = route('admin.podcasts.update', $podcast);
    $submitLabel = 'Update Episode';
@endphp

@section('content')
    @include('admin.partials.messages')
    @include('admin.content.podcasts._form', ['podcast' => $podcast])
@endsection
