<?php

namespace FilamentLiveTheme;

use Filament\Support\Assets\Js;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Support\ServiceProvider;

class LiveThemeServiceProvider extends ServiceProvider
{
    public const PACKAGE = 'cimple-tsio/filament-live-theme';

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'filament-live-theme');
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        FilamentAsset::register([
            Js::make('compiler', __DIR__.'/../resources/js/compiler.js')->loadedOnRequest(),
            Js::make('editor', __DIR__.'/../resources/js/editor.js')->loadedOnRequest(),
        ], self::PACKAGE);
    }
}
