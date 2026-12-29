{{-- Store buttons; each shows only once its store link is configured. --}}
@php($android = config('inside.apps.android_store_url'))
@php($ios = config('inside.apps.ios_store_url'))
@if (filled($android) || filled($ios))
    <div class="buttons">
        @if (filled($android))
            <a class="button" href="{{ $android }}" rel="noopener">حمّل التطبيق من Google Play</a>
        @endif
        @if (filled($ios))
            <a class="button" href="{{ $ios }}" rel="noopener">حمّل التطبيق من App Store</a>
        @endif
    </div>
@endif
