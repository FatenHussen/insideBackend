@extends('web.layout')

@section('title', $publisher['commercial_name'].' — INSIDE')
@section('description', $publisher['description'] ?? $publisher['commercial_name'])

@push('meta')
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $publisher['commercial_name'] }}">
    @if ($publisher['logo_url'])
        <meta property="og:image" content="{{ $publisher['logo_url'] }}">
    @endif
@endpush

@section('content')
    <div class="card">
        @if ($publisher['cover_url'])
            <img class="cover" src="{{ $publisher['cover_url'] }}" alt="{{ $publisher['commercial_name'] }}">
        @endif
        <h1>{{ $publisher['commercial_name'] }}</h1>
        @if (filled($publisher['description']))
            <p>{{ $publisher['description'] }}</p>
        @endif
        @if (filled($publisher['region']['name_ar'] ?? null))
            <p class="muted">{{ $publisher['region']['name_ar'] }}</p>
        @endif
        <p class="muted">{{ $summary }}</p>
    </div>
    <p>تصفّح المشاريع والفرص وتواصل من تطبيق INSIDE.</p>
    @include('web.download-buttons')
@endsection
