@extends('web.layout')

@section('title', $page->title_ar.' — INSIDE')

@section('content')
    <h1>{{ $page->title_ar }}</h1>
    <p class="muted">آخر تحديث: {{ $page->published_at?->locale('ar')->translatedFormat('j F Y') }} · الإصدار {{ $page->version }}</p>
    <div class="text">{{ $page->body_ar }}</div>

    @if (filled($page->body_en))
        <div dir="ltr" lang="en" class="card">
            <h2 style="margin-top:0">{{ $page->title_en ?? $page->title_ar }}</h2>
            <div class="text">{{ $page->body_en }}</div>
        </div>
    @endif
@endsection
