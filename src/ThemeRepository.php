<?php

namespace FilamentLiveTheme;

use FilamentLiveTheme\Models\LiveTheme;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

class ThemeRepository
{
    public function find(string $panelId): Theme
    {
        try {
            return Theme::from(Cache::rememberForever(
                $this->cacheKey($panelId),
                fn (): array => LiveTheme::query()->firstWhere('panel', $panelId)->theme ?? [],
            ));
        } catch (QueryException $exception) {
            // A missing table must not take the whole panel down, for example before migrating.
            report($exception);

            return Theme::from([]);
        }
    }

    public function save(string $panelId, Theme $theme): void
    {
        LiveTheme::query()->updateOrCreate(['panel' => $panelId], ['theme' => $theme->toArray()]);

        Cache::forget($this->cacheKey($panelId));
    }

    private function cacheKey(string $panelId): string
    {
        return "filament-live-theme:{$panelId}";
    }
}
