<?php

namespace FilamentLiveTheme;

/**
 * Describes every part of a panel that can be styled, and the CSS each setting produces.
 *
 * This is the single source of truth: the PHP compiler, the JavaScript live preview and the
 * editor's controls are all driven by it. Only what is listed here can ever be saved.
 *
 * In a rule key, `&` stands for the component's selector. A key without `&` is used as is.
 * Keys with `:hover` are automatic hover effects, which only apply to the base state.
 *
 * @phpstan-type Property array{
 *     label: string,
 *     type: 'color'|'number'|'select'|'font',
 *     group: string,
 *     rules: array<string, array<string, string>>,
 *     shared?: bool,
 *     min?: int|float,
 *     max?: int|float,
 *     step?: int|float,
 *     unit?: string,
 *     default?: int|float,
 *     values?: array<string, string>,
 *     read?: array{css: string, within?: string},
 * }
 * @phpstan-type Component array{
 *     label: string,
 *     selectors: array<string, string>,
 *     stateProperties: list<string>,
 *     properties: array<string, Property>,
 * }
 */
class Schema
{
    public const STATES = ['base', 'hover', 'active'];

    /**
     * Fonts offered by the editor, with their Bunny Fonts slug. A null slug needs no download.
     */
    public const FONTS = [
        'System' => null,
        'Inter' => 'inter',
        'DM Sans' => 'dm-sans',
        'Figtree' => 'figtree',
        'IBM Plex Sans' => 'ibm-plex-sans',
        'Manrope' => 'manrope',
        'Nunito' => 'nunito',
        'Space Grotesk' => 'space-grotesk',
        'Fraunces' => 'fraunces',
        'Lora' => 'lora',
        'Source Serif 4' => 'source-serif-4',
        'JetBrains Mono' => 'jetbrains-mono',
    ];

    private const SHADOWS = [
        'none' => '0 0 #0000',
        'small' => '0 1px 2px rgb(0 0 0 / 0.08)',
        'medium' => '0 4px 12px -2px rgb(0 0 0 / 0.12)',
        'large' => '0 12px 28px -6px rgb(0 0 0 / 0.18)',
        'huge' => '0 24px 56px -12px rgb(0 0 0 / 0.28)',
        'hard' => '4px 4px 0 0 rgb(0 0 0 / 0.85)',
    ];

    /**
     * Tailwind composes shadows and rings from these variables, so each can be replaced on its own.
     */
    private const SHADOW_STACK = 'var(--tw-inset-shadow), var(--tw-inset-ring-shadow), var(--tw-ring-offset-shadow), var(--tw-ring-shadow), var(--tw-shadow)';

    /**
     * Black or white, whichever is readable on the chosen colour.
     */
    private const CONTRAST = 'oklch(from {value} clamp(0, (0.68 - l) * 1000, 1) 0 0)';

    /**
     * The chosen text colour of the primary button, or a readable one.
     */
    private const PRIMARY_TEXT = 'var(--lt-button-primary-text, '.self::CONTRAST.')';

    private const DARKER = 'color-mix(in oklab, {value} 88%, black)';

    /**
     * @return array<string, Component>
     */
    public static function components(): array
    {
        return [
            'global' => self::component('Whole panel', ':root', [
                'accent' => self::color('Accent colour', [
                    ':root' => self::palette('primary'),
                    '.fi-btn.fi-color-primary:not(.fi-outlined)' => ['background-color' => '{value}', 'color' => self::PRIMARY_TEXT],
                    '.fi-btn.fi-color-primary:not(.fi-outlined):hover' => ['background-color' => self::DARKER, 'color' => self::PRIMARY_TEXT],
                    '.fi-btn.fi-color-primary:not(.fi-outlined) > .fi-icon' => ['color' => 'inherit'],
                ], shared: true, read: ['css' => '--primary-600']),
                'font' => self::font('Font', [':root' => ['--font-family' => '{value}']]),
            ]),
            'page' => self::component('Page background', '.fi-body', [
                ...self::background(),
                'color' => self::color('Text', ['&' => ['color' => '{value}']], group: 'Text', read: ['css' => 'color']),
            ]),
            'sidebar' => self::component('Sidebar', '.fi-sidebar', [
                ...self::background(),
                'edge' => self::color('Edge line', ['&' => ['border-inline-end' => '1px solid {value}']], group: 'Border'),
                'width' => self::number('Width', ['&' => ['--sidebar-width' => '{value}']], 200, 400, 4, group: 'Size', read: ['css' => 'width']),
            ]),
            'nav-item' => self::component('Navigation item', '.fi-sidebar-item > .fi-sidebar-item-btn', [
                'background' => self::color('Background', ['&' => ['background-color' => '{value}']], read: ['css' => 'background-color']),
                'color' => self::color('Text', ['& > .fi-sidebar-item-label' => ['color' => '{value}']], group: 'Text', read: ['css' => 'color', 'within' => '.fi-sidebar-item-label']),
                'icon' => self::color('Icon', ['& > .fi-icon' => ['color' => '{value}']], group: 'Text', read: ['css' => 'color', 'within' => '.fi-icon']),
                'size' => self::number('Text size', ['& > .fi-sidebar-item-label' => ['font-size' => '{value}']], 11, 20, group: 'Text', read: ['css' => 'font-size', 'within' => '.fi-sidebar-item-label']),
                'weight' => self::weight('& > .fi-sidebar-item-label'),
                'radius' => self::radius(),
                'padding' => self::number('Height padding', ['&' => ['padding-block' => '{value}']], 2, 20, group: 'Size', read: ['css' => 'padding-top']),
            ], states: [
                'hover' => '.fi-sidebar-item > .fi-sidebar-item-btn:hover',
                'active' => '.fi-sidebar-item.fi-active > .fi-sidebar-item-btn',
            ], stateProperties: ['background', 'color', 'icon', 'weight']),
            'nav-group' => self::component('Navigation group title', '.fi-sidebar-group-label', self::text()),
            'topbar' => self::component('Top bar', '.fi-topbar', [
                ...self::background(),
                ...self::border(),
                'shadow' => self::shadow(),
                'height' => self::number('Height', ['.fi-body' => ['--topbar-height' => '{value}']], 44, 96, group: 'Size', read: ['css' => 'height']),
            ]),
            'heading' => self::component('Page title', '.fi-header-heading', [
                ...self::text(maxSize: 56),
                'font' => self::font('Font', ['&' => ['font-family' => '{value}']], group: 'Text'),
            ]),
            'card' => self::component('Card', '.fi-section:not(.fi-section-not-contained):not(.fi-aside)', [
                ...self::background(),
                'heading' => self::color('Title', ['& > .fi-section-header .fi-section-header-heading' => ['color' => '{value}']], group: 'Text', read: ['css' => 'color', 'within' => '.fi-section-header-heading']),
                ...self::box(),
            ]),
            'stat' => self::component('Stat', '.fi-wi-stats-overview-stat', [
                ...self::background(),
                'label' => self::color('Label', ['& .fi-wi-stats-overview-stat-label' => ['color' => '{value}']], group: 'Text', read: ['css' => 'color', 'within' => '.fi-wi-stats-overview-stat-label']),
                'value' => self::color('Number', ['& .fi-wi-stats-overview-stat-value' => ['color' => '{value}']], group: 'Text', read: ['css' => 'color', 'within' => '.fi-wi-stats-overview-stat-value']),
                'size' => self::number('Number size', ['& .fi-wi-stats-overview-stat-value' => ['font-size' => '{value}', 'line-height' => '1.2']], 18, 64, group: 'Text', read: ['css' => 'font-size', 'within' => '.fi-wi-stats-overview-stat-value']),
                ...self::box(),
                'padding' => self::number('Padding', ['&' => ['padding' => '{value}']], 8, 48, group: 'Size', read: ['css' => 'padding-top']),
            ]),
            'table' => self::component('Table', '.fi-ta-ctn', [...self::background(), ...self::box()]),
            'table-header' => self::component('Table header', '.fi-ta-table > thead > tr', [
                'background' => self::color('Background', ['&' => ['background-color' => '{value}']], read: ['css' => 'background-color']),
                ...self::text('& > .fi-ta-header-cell', '.fi-ta-header-cell'),
            ]),
            'table-row' => self::component('Table row', '.fi-ta-table > tbody > .fi-ta-row', [
                'background' => self::color('Background', ['&' => ['background-color' => '{value}']], read: ['css' => 'background-color']),
                'stripe' => self::color('Every second row', ['&:nth-child(even)' => ['background-color' => '{value}']]),
                'line' => self::color('Divider', ['&' => ['border-color' => '{value}']], group: 'Border'),
                'size' => self::number('Text size', ['& .fi-ta-text-item' => ['font-size' => '{value}']], 11, 20, group: 'Text', read: ['css' => 'font-size', 'within' => '.fi-ta-text-item']),
                'padding' => self::number('Row padding', ['& .fi-ta-text:not(.fi-inline)' => ['padding-block' => '{value}']], 2, 32, group: 'Size', read: ['css' => 'padding-top', 'within' => '.fi-ta-text']),
            ], states: ['hover' => '.fi-ta-table > tbody > .fi-ta-row:hover'], stateProperties: ['background']),
            'input' => self::component('Input', '.fi-input-wrp', [
                'background' => self::color('Background', ['&' => ['background-color' => '{value}']], read: ['css' => 'background-color']),
                'color' => self::color('Text', ['& :is(.fi-input, .fi-select-input, .fi-select-input-btn)' => ['color' => '{value}']], group: 'Text', read: ['css' => 'color', 'within' => 'input, select']),
                ...self::border('&:not(:focus-within, .fi-invalid)'),
                'focus' => self::color('Focus border', ['&:focus-within:not(.fi-invalid)' => ['--tw-ring-shadow' => '0 0 0 2px {value}', 'box-shadow' => self::SHADOW_STACK]], group: 'Border'),
                'radius' => self::radius(),
                'shadow' => self::shadow(),
            ]),
            'button' => self::component('All buttons', '.fi-btn', [
                'size' => self::number('Text size', ['&' => ['font-size' => '{value}']], 11, 20, group: 'Text', read: ['css' => 'font-size']),
                'weight' => self::weight(),
                'transform' => self::transform(),
                'radius' => self::radius(),
                'shadow' => self::shadow('&:not(:focus-visible)'),
                'padding' => self::number('Side padding', ['&' => ['padding-inline' => '{value}']], 4, 40, group: 'Size', read: ['css' => 'padding-left']),
            ]),
            'button-primary' => self::component('Primary button', '.fi-btn.fi-color-primary:not(.fi-outlined)', self::button(), states: [
                'hover' => '.fi-btn.fi-color-primary:not(.fi-outlined):hover',
            ], stateProperties: ['background', 'gradient', 'color', 'borderColor']),
            'button-neutral' => self::component('Neutral button', '.fi-btn:not(.fi-color):not(.fi-outlined)', self::button(), states: [
                'hover' => '.fi-btn:not(.fi-color):not(.fi-outlined):hover',
            ], stateProperties: ['background', 'gradient', 'color', 'borderColor']),
            'badge' => self::component('Badge', '.fi-badge', [
                'size' => self::number('Text size', ['&' => ['font-size' => '{value}']], 9, 18, group: 'Text', read: ['css' => 'font-size']),
                'weight' => self::weight(),
                'transform' => self::transform(),
                'radius' => self::radius(),
                'padding' => self::number('Side padding', ['&' => ['padding-inline' => '{value}']], 2, 24, group: 'Size', read: ['css' => 'padding-left']),
            ]),
            'tabs' => self::component('Tabs', '.fi-tabs:not(.fi-contained)', [...self::background(), ...self::box()]),
            'dropdown' => self::component('Dropdown menu', '.fi-dropdown-panel', [...self::background(), ...self::box()]),
            'modal' => self::component('Modal', '.fi-modal-window', [...self::background(), ...self::box()]),
            'login-page' => self::component('Login background', '.fi-simple-layout', self::background()),
            'login-card' => self::component('Login card', '.fi-simple-main', [
                ...self::background(),
                'heading' => self::color('Title', ['& .fi-simple-header-heading' => ['color' => '{value}']], group: 'Text', read: ['css' => 'color', 'within' => '.fi-simple-header-heading']),
                ...self::box(),
            ]),
        ];
    }

    /**
     * @param  array<string, Property>  $properties
     * @param  array<string, string>  $states
     * @param  list<string>  $stateProperties
     * @return Component
     */
    private static function component(string $label, string $selector, array $properties, array $states = [], array $stateProperties = []): array
    {
        return [
            'label' => $label,
            'selectors' => ['base' => $selector, ...$states],
            'stateProperties' => $stateProperties,
            'properties' => $properties,
        ];
    }

    /**
     * Colours are stored separately for light and dark mode, unless they are shared.
     *
     * @param  array<string, array<string, string>>  $rules
     * @param  array{css: string, within?: string}|null  $read
     * @return Property
     */
    private static function color(string $label, array $rules, string $group = 'Fill', bool $shared = false, ?array $read = null): array
    {
        return array_filter(['label' => $label, 'type' => 'color', 'group' => $group, 'rules' => $rules, 'shared' => $shared, 'read' => $read]);
    }

    /**
     * @param  array<string, array<string, string>>  $rules
     * @param  array{css: string, within?: string}|null  $read
     * @return Property
     */
    private static function number(string $label, array $rules, int|float $min, int|float $max, int|float $step = 1, string $unit = 'px', string $group = 'Shape', ?array $read = null): array
    {
        return [
            'label' => $label, 'type' => 'number', 'group' => $group, 'rules' => $rules, 'shared' => true,
            'min' => $min, 'max' => $max, 'step' => $step, 'unit' => $unit, ...($read ? ['read' => $read] : []),
        ];
    }

    /**
     * @param  array<string, array<string, string>>  $rules
     * @param  array<string, string>  $values
     * @return Property
     */
    private static function select(string $label, array $rules, array $values, string $group): array
    {
        return ['label' => $label, 'type' => 'select', 'group' => $group, 'rules' => $rules, 'shared' => true, 'values' => $values];
    }

    /**
     * @param  array<string, array<string, string>>  $rules
     * @return Property
     */
    private static function font(string $label, array $rules, string $group = 'Fill'): array
    {
        $values = [];

        foreach (array_keys(self::FONTS) as $font) {
            $values[$font] = $font === 'System' ? 'ui-sans-serif' : "'{$font}'";
        }

        return ['type' => 'font'] + self::select($label, $rules, $values, $group);
    }

    /**
     * @return array<string, Property>
     */
    private static function background(): array
    {
        return [
            'background' => self::color('Background', ['&' => ['background-color' => '{value}', '--lt-{id}-from' => '{value}']], read: ['css' => 'background-color']),
            'gradient' => self::color('Blend into', ['&' => ['background-image' => 'linear-gradient(var(--lt-{id}-angle, 160deg), var(--lt-{id}-from, transparent), {value})']]),
            'angle' => self::number('Blend angle', ['&' => ['--lt-{id}-angle' => '{value}']], 0, 360, 5, 'deg', 'Fill') + ['default' => 160],
        ];
    }

    /**
     * @return array<string, Property>
     */
    private static function border(string $rule = '&'): array
    {
        $ring = [
            '--tw-ring-shadow' => '0 0 0 var(--lt-{id}-bw, 1px) var(--lt-{id}-bc, rgb(128 128 128 / 0.25))',
            'box-shadow' => self::SHADOW_STACK,
        ];

        return [
            'borderColor' => self::color('Border', [$rule => ['--lt-{id}-bc' => '{value}', ...$ring]], group: 'Border'),
            'borderWidth' => self::number('Border width', [$rule => ['--lt-{id}-bw' => '{value}', ...$ring]], 0, 6, 0.5, group: 'Border') + ['default' => 1],
        ];
    }

    /**
     * @return array<string, Property>
     */
    private static function box(): array
    {
        return [...self::border(), 'radius' => self::radius(), 'shadow' => self::shadow()];
    }

    /**
     * @return Property
     */
    private static function radius(): array
    {
        return self::number('Corners', ['&' => ['border-radius' => '{value}']], 0, 40, read: ['css' => 'border-top-left-radius']);
    }

    /**
     * @return Property
     */
    private static function shadow(string $rule = '&'): array
    {
        return self::select('Shadow', [$rule => ['--tw-shadow' => '{value}', 'box-shadow' => self::SHADOW_STACK]], self::SHADOWS, 'Shape');
    }

    /**
     * @return Property
     */
    private static function weight(string $rule = '&'): array
    {
        return self::select('Weight', [$rule => ['font-weight' => '{value}']], [
            'light' => '300', 'normal' => '400', 'medium' => '500', 'semibold' => '600', 'bold' => '700',
        ], 'Text');
    }

    /**
     * @return Property
     */
    private static function transform(string $rule = '&'): array
    {
        return self::select('Case', [$rule => ['text-transform' => '{value}']], ['as typed' => 'none', 'uppercase' => 'uppercase', 'lowercase' => 'lowercase'], 'Text');
    }

    /**
     * @return array<string, Property>
     */
    private static function text(string $rule = '&', ?string $within = null, int $maxSize = 24): array
    {
        $read = fn (string $css): array => array_filter(['css' => $css, 'within' => $within]);

        return [
            'color' => self::color('Text', [$rule => ['color' => '{value}']], group: 'Text', read: $read('color')),
            'size' => self::number('Text size', [$rule => ['font-size' => '{value}', 'line-height' => '1.4']], 10, $maxSize, group: 'Text', read: $read('font-size')),
            'weight' => self::weight($rule),
            'transform' => self::transform($rule),
            'spacing' => self::number('Letter spacing', [$rule => ['letter-spacing' => '{value}']], -0.05, 0.2, 0.005, 'em', 'Text'),
        ];
    }

    /**
     * @return array<string, Property>
     */
    private static function button(): array
    {
        $text = 'var(--lt-{id}-text, '.self::CONTRAST.')';

        return [
            // Without a hover or text colour of its own, a restyled button still reacts to the pointer and stays readable.
            'background' => self::color('Background', [
                '&' => ['background-color' => '{value}', '--lt-{id}-from' => '{value}', 'color' => $text],
                '& > .fi-icon' => ['color' => 'inherit'],
                '&:hover' => ['background-color' => self::DARKER, '--lt-{id}-from' => self::DARKER, 'color' => $text],
            ], read: ['css' => 'background-color']),
            'gradient' => self::background()['gradient'],
            'angle' => self::background()['angle'],
            'color' => self::color('Text', ['&' => ['color' => '{value}', '--lt-{id}-text' => '{value}'], '& > .fi-icon' => ['color' => '{value}']], group: 'Text', read: ['css' => 'color']),
            ...self::border('&:not(:focus-visible)'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function palette(string $name): array
    {
        $mixes = [
            50 => ['7%', 'white'], 100 => ['14%', 'white'], 200 => ['28%', 'white'], 300 => ['48%', 'white'], 400 => ['72%', 'white'],
            500 => ['88%', 'white'], 600 => ['100%', 'white'], 700 => ['84%', 'black'], 800 => ['68%', 'black'], 900 => ['54%', 'black'], 950 => ['36%', 'black'],
        ];
        $palette = [];

        foreach ($mixes as $shade => [$amount, $with]) {
            $palette["--{$name}-{$shade}"] = $shade === 600 ? '{value}' : "color-mix(in oklab, {value} {$amount}, {$with})";
        }

        return $palette;
    }
}
