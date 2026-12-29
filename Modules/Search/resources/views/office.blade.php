@extends('web.layout')

@section('title', $office['commercial_name'].' — INSIDE')
@section('description', $office['description'] ?? $office['commercial_name'])

@push('meta')
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $office['commercial_name'] }}">
    @if ($office['logo_url'])
        <meta property="og:image" content="{{ $office['logo_url'] }}">
    @endif
@endpush

@section('content')
    <div class="card">
        @if ($office['cover_url'])
            <img class="cover" src="{{ $office['cover_url'] }}" alt="{{ $office['commercial_name'] }}">
        @endif
        <h1>{{ $office['commercial_name'] }}</h1>
        @if (filled($office['description']))
            <p>{{ $office['description'] }}</p>
        @endif
        @if (filled($office['region']['name_ar'] ?? null))
            <p class="muted">{{ $office['region']['name_ar'] }}</p>
        @endif
        <p class="muted">{{ $listingsCount }} عقار منشور</p>
    </div>
    <p>تصفّح عقارات المكتب وتواصل معه من تطبيق INSIDE.</p>
    @include('web.download-buttons')
@endsection
