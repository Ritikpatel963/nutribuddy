@extends('layouts.admin')

@php
    $title = 'Edit Podcast Short';
    $subTitle = 'Content / Podcast Shorts / Edit';
    $formAction = route('admin.podcast-shorts.update', $short);
    $submitLabel = 'Update Short';
@endphp

@section('content')
    @include('admin.partials.messages')
    @include('admin.content.podcast-shorts._form', ['short' => $short])
@endsection
