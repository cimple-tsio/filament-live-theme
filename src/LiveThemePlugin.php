<?php

namespace FilamentLiveTheme;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Support\Concerns\EvaluatesClosures;
use Filament\View\PanelsRenderHook;
use FilamentLiveTheme\Http\PublishThemeController;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

class LiveThemePlugin implements Plugin
{
    use EvaluatesClosures;

    protected bool|Closure|null $authorization = null;

    protected bool|Closure $hasCustomCss = true;

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static */
        return Filament::getCurrentPanel()->getPlugin('live-theme');
    }

    public function getId(): string
    {
        return 'live-theme';
    }

    /**
     * Decide who may change the theme. Without this, the editor only works in the local environment.
     */
    public function authorize(bool|Closure $condition): static
    {
        $this->authorization = $condition;

        return $this;
    }

    public function customCss(bool|Closure $condition = true): static
    {
        $this->hasCustomCss = $condition;

        return $this;
    }

    public function canEdit(): bool
    {
        $user = Filament::auth()->user();

        if ($user === null) {
            return false;
        }

        if ($this->authorization === null) {
            return app()->isLocal();
        }

        return (bool) $this->evaluate($this->authorization, ['user' => $user]);
    }

    public function allowsCustomCss(): bool
    {
        return (bool) $this->evaluate($this->hasCustomCss);
    }

    public function register(Panel $panel): void
    {
        $panel
            ->renderHook(PanelsRenderHook::STYLES_AFTER, fn (): View => $this->renderStyles($panel))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): ?View => $this->canEdit() ? $this->renderEditor($panel) : null)
            ->authenticatedRoutes(function (): void {
                Route::put('/live-theme', PublishThemeController::class)->name('live-theme.publish');
            });
    }

    public function boot(Panel $panel): void {}

    protected function renderStyles(Panel $panel): View
    {
        $theme = $this->publishedTheme($panel);

        return view('filament-live-theme::styles', [
            'css' => $theme->toCss(),
            'fontsUrl' => $theme->fontsUrl(),
        ]);
    }

    protected function renderEditor(Panel $panel): View
    {
        return view('filament-live-theme::editor', [
            'config' => [
                'panel' => $panel->getId(),
                'publishUrl' => $panel->route('live-theme.publish'),
                'csrfToken' => csrf_token(),
                'hasDarkMode' => $panel->hasDarkMode() && ! $this->isDarkModeForced($panel),
                'allowsCustomCss' => $this->allowsCustomCss(),
                'published' => $this->publishedTheme($panel)->toArray(),
                'schema' => [
                    'states' => Schema::STATES,
                    'components' => Schema::components(),
                    'fonts' => Schema::FONTS,
                ],
                'presets' => array_map(
                    fn (string $path): array => File::json($path, JSON_THROW_ON_ERROR),
                    File::glob(__DIR__.'/../resources/themes/*.json'),
                ),
            ],
        ]);
    }

    /**
     * Early Filament 4 releases use a different name for this method.
     */
    protected function isDarkModeForced(Panel $panel): bool
    {
        return method_exists($panel, 'isDarkModeForced') ? $panel->isDarkModeForced() : $panel->hasDarkModeForced();
    }

    protected function publishedTheme(Panel $panel): Theme
    {
        $theme = app(ThemeRepository::class)->find($panel->getId());

        return $this->allowsCustomCss() ? $theme : $theme->withoutCustomCss();
    }
}
