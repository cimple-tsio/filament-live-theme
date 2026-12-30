<?php

namespace FilamentLiveTheme;

/**
 * A cleaned theme: whatever goes in, only known components, properties and valid values survive.
 *
 * @phpstan-type Styles array<string, array<string, array<string, array<string, string|int|float>>>>
 */
final readonly class Theme
{
    public const MAX_CUSTOM_CSS_LENGTH = 50_000;

    /**
     * @param  Styles  $styles  Values keyed by component, state, mode (shared, light or dark) and property.
     */
    private function __construct(
        public array $styles,
        public string $customCss,
    ) {}

    /**
     * @param  array<mixed>  $data
     */
    public static function from(array $data): self
    {
        $styles = [];

        foreach (Schema::components() as $componentId => $component) {
            foreach (array_keys($component['selectors']) as $state) {
                foreach ($component['properties'] as $propertyId => $property) {
                    if ($state !== 'base' && ! in_array($propertyId, $component['stateProperties'], true)) {
                        continue;
                    }

                    foreach (($property['shared'] ?? false) ? ['shared'] : ['light', 'dark'] as $mode) {
                        $value = data_get($data, ['styles', $componentId, $state, $mode, $propertyId]);

                        if (self::isValid($property, $value)) {
                            $styles[$componentId][$state][$mode][$propertyId] = $value;
                        }
                    }
                }
            }
        }

        $customCss = $data['customCss'] ?? '';

        return new self($styles, is_string($customCss) && self::isSafeCss($customCss) ? mb_substr($customCss, 0, self::MAX_CUSTOM_CSS_LENGTH) : '');
    }

    /**
     * CSS that loads a file can send data from the page to another server, so nothing that loads is allowed.
     */
    public static function isSafeCss(string $css): bool
    {
        // CSS reads "\75 rl(" as "url(", so look at the text the way a browser does.
        $plain = preg_replace_callback(
            '/\\\\(?:([0-9a-f]{1,6})(?:\r\n|[ \t\r\n\f])?|([^\r\n\f]))/i',
            fn (array $match): string => isset($match[2]) ? $match[2] : (hexdec($match[1]) < 128 ? chr(hexdec($match[1])) : '?'),
            $css,
        );

        return $plain !== null && preg_match('/(?:url|src|image|image-set)\(|@import/i', $plain) === 0;
    }

    public function withoutCustomCss(): self
    {
        return new self($this->styles, '');
    }

    public function isEmpty(): bool
    {
        return $this->styles === [] && $this->customCss === '';
    }

    public function toCss(): string
    {
        $css = '';

        foreach (Schema::components() as $id => $component) {
            foreach (Schema::STATES as $state) {
                foreach (['shared' => '', 'light' => ':where(html:not(.dark)) ', 'dark' => ':where(html.dark) '] as $mode => $prefix) {
                    foreach ($component['properties'] as $propertyId => $property) {
                        $value = $this->styles[$id][$state][$mode][$propertyId] ?? null;

                        if ($value === null) {
                            continue;
                        }

                        $value = isset($property['values']) ? $property['values'][$value] : $value.($property['unit'] ?? '');

                        foreach ($property['rules'] as $selector => $declarations) {
                            if ($state !== 'base' && str_contains($selector, ':hover')) {
                                continue;
                            }

                            $css .= $prefix.str_replace('&', $component['selectors'][$state], $selector).'{';

                            foreach ($declarations as $name => $template) {
                                $css .= strtr("{$name}:{$template};", ['{id}' => $id, '{value}' => $value]);
                            }

                            $css .= "}\n";
                        }
                    }
                }
            }
        }

        // An escaped slash means the same in CSS, but keeps the text from closing its <style> tag.
        return $css.str_replace('</', '<\/', $this->customCss);
    }

    public function fontsUrl(): ?string
    {
        $slugs = [];

        foreach (Schema::components() as $id => $component) {
            foreach ($component['properties'] as $propertyId => $property) {
                $font = $property['type'] === 'font' ? ($this->styles[$id]['base']['shared'][$propertyId] ?? null) : null;

                if ($font !== null && Schema::FONTS[$font] !== null) {
                    $slugs[] = Schema::FONTS[$font].':400,500,600,700';
                }
            }
        }

        return $slugs === [] ? null : 'https://fonts.bunny.net/css?family='.implode('|', array_unique($slugs)).'&display=swap';
    }

    /**
     * @return array{styles: Styles|object, customCss: string}
     */
    public function toArray(): array
    {
        return ['styles' => $this->styles ?: (object) [], 'customCss' => $this->customCss];
    }

    /**
     * @param  array<string, mixed>  $property
     */
    private static function isValid(array $property, mixed $value): bool
    {
        return match ($property['type']) {
            'color' => is_string($value) && preg_match('/\A#(?:[0-9a-f]{6}|[0-9a-f]{8})\z/i', $value) === 1,
            'number' => (is_int($value) || is_float($value)) && $value >= $property['min'] && $value <= $property['max'],
            default => is_string($value) && isset($property['values'][$value]),
        };
    }
}
