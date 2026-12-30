<?php

namespace FilamentLiveTheme\Http;

use Filament\Facades\Filament;
use FilamentLiveTheme\LiveThemePlugin;
use FilamentLiveTheme\Theme;
use FilamentLiveTheme\ThemeRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublishThemeController
{
    public function __invoke(Request $request, ThemeRepository $themes): JsonResponse
    {
        $plugin = LiveThemePlugin::get();

        abort_unless($plugin->canEdit(), 403);

        $data = $request->validate([
            'theme' => ['present', 'array'],
            'theme.styles' => ['array'],
            'theme.customCss' => ['nullable', 'string', 'max:'.Theme::MAX_CUSTOM_CSS_LENGTH],
        ]);

        $theme = Theme::from($data['theme']);

        if (! $plugin->allowsCustomCss()) {
            $theme = $theme->withoutCustomCss();
        }

        $themes->save(Filament::getCurrentPanel()->getId(), $theme);

        return response()->json(['theme' => $theme->toArray()]);
    }
}
