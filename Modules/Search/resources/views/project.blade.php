@extends('web.layout')

@php($place = collect([data_get($project, 'location.neighborhood.name.ar'), data_get($project, 'location.region.name_ar') ?? data_get($project, 'location.region.name.ar'), data_get($project, 'location.governorate.name_ar') ?? data_get($project, 'location.governorate.name.ar')])->filter()->implode('، '))

@section('title', $project['name'].' — INSIDE')
@section('description', $place !== '' ? $place : $project['name'])

@push('meta')
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $project['name'] }}">
    <meta property="og:url" content="{{ $project['share_url'] }}">
    @if ($project['cover_image_url'])
        <meta property="og:image" content="{{ $project['cover_image_url'] }}">
    @endif
@endpush

@section('content')
    <div class="card">
        @if ($project['cover_image_url'])
            <img class="cover" src="{{ $project['cover_image_url'] }}" alt="{{ $project['name'] }}">
        @endif
        <h1>{{ $project['name'] }}</h1>
        @if (filled($project['description']))
            <p>{{ $project['description'] }}</p>
        @endif
        @if ($place !== '')
            <p class="muted">{{ $place }}</p>
        @endif
        <p class="muted">{{ $project['units_count'] }} وحدة · التسليم <span dir="ltr">{{ $project['delivery_date'] }}</span></p>
    </div>
    <p>افتح المشروع بتطبيق INSIDE لتشوف الوحدات والأسعار ومراحل التنفيذ.</p>
    @include('web.download-buttons')
@endsection
