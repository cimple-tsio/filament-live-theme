@use('Filament\Support\Facades\FilamentAsset')
@use('FilamentLiveTheme\LiveThemeServiceProvider')

<script type="application/json" id="live-theme-config">@json($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR)</script>

<live-theme-editor wire:ignore></live-theme-editor>

@php($nonce = \Illuminate\Support\Facades\Vite::cspNonce())
@foreach (['compiler', 'editor'] as $script)
    <script
        src="{{ FilamentAsset::getScriptSrc($script, LiveThemeServiceProvider::PACKAGE) }}"
        data-navigate-once
        @if (filled($nonce)) nonce="{{ $nonce }}" @endif
    ></script>
@endforeach
