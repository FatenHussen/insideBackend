@extends('web.layout')

@section('title', 'غير متاح — INSIDE')

@section('content')
    <h1>{{ $message }}</h1>
    <p class="muted">فيك تلاقي عقارات تانية بتطبيق INSIDE.</p>
    @include('web.download-buttons')
@endsection
