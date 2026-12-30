@if ($fontsUrl)
    <link rel="stylesheet" href="{{ $fontsUrl }}" data-live-theme />
@endif

<style data-live-theme @if (filled($nonce = \Illuminate\Support\Facades\Vite::cspNonce())) nonce="{{ $nonce }}" @endif>
{!! $css !!}
</style>
