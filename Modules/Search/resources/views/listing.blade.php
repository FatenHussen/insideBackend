@extends('web.layout')

@php($place = collect([$listing['location']['neighborhood']['name_ar'] ?? null, $listing['location']['region']['name_ar'] ?? null, $listing['location']['governorate']['name_ar'] ?? null])->filter()->implode('، '))
@php($price = $listing['price']['amount'] === null ? null : number_format((float) $listing['price']['amount']).' '.$listing['price']['currency'].($listing['price']['period'] === 'monthly' ? ' شهرياً' : ''))

@section('title', ($listing['title'] ?? 'عقار').' — INSIDE')
@section('description', trim(($price ?? '').' · '.$place, ' ·'))

@push('meta')
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $listing['title'] ?? 'عقار على INSIDE' }}">
    <meta property="og:description" content="{{ trim(($price ?? '').' · '.$place, ' ·') }}">
    <meta property="og:url" content="{{ $listing['share_url'] }}">
    @if ($listing['cover_image_url'])
        <meta property="og:image" content="{{ $listing['cover_image_url'] }}">
    @endif
@endpush

@section('content')
    <div class="card">
        @if ($listing['cover_image_url'])
            <img class="cover" src="{{ $listing['cover_image_url'] }}" alt="{{ $listing['title'] }}">
        @endif
        <h1>{{ $listing['title'] }}</h1>
        @if ($price)
            <p><strong dir="ltr">{{ $price }}</strong></p>
        @endif
        @if ($place !== '')
            <p class="muted">{{ $place }}</p>
        @endif
        <p class="muted">رقم الإعلان: <span dir="ltr">{{ $listing['reference'] }}</span></p>
    </div>
    <p>افتح الإعلان بتطبيق INSIDE لتشوف التفاصيل والصور وتتواصل.</p>
    @include('web.download-buttons')
@endsection
