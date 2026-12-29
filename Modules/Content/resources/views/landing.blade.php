@extends('web.layout')

@section('title', 'INSIDE — '.$headline)
@section('description', $body)

@section('content')
    <h1>{{ $headline }}</h1>
    @if (filled($body))
        <p class="muted">{{ $body }}</p>
    @endif

    @include('web.download-buttons')

    @if (filled($support['phone']) || filled($support['whatsapp']) || filled($support['email']))
        <div class="card">
            <h2 style="margin-top:0">تواصل معنا</h2>
            @if (filled($support['phone']))
                <p>اتصال: <a href="tel:{{ $support['phone'] }}" dir="ltr">{{ $support['phone'] }}</a></p>
            @endif
            @if (filled($support['whatsapp_url']))
                <p>واتساب: <a href="{{ $support['whatsapp_url'] }}" dir="ltr" rel="noopener">{{ $support['whatsapp'] }}</a></p>
            @endif
            @if (filled($support['email']))
                <p>بريد: <a href="mailto:{{ $support['email'] }}" dir="ltr">{{ $support['email'] }}</a></p>
            @endif
            @if (filled($support['hours_ar']))
                <p class="muted">{{ $support['hours_ar'] }}</p>
            @endif
        </div>
    @endif
@endsection
