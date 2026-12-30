<?php

namespace FilamentLiveTheme\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * The published theme of one panel.
 *
 * @property string $panel
 * @property array<mixed> $theme
 */
class LiveTheme extends Model
{
    protected $table = 'live_themes';

    protected $fillable = ['panel', 'theme'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['theme' => 'array'];
    }
}
