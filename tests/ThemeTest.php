<?php

namespace FilamentLiveTheme\Tests;

use FilamentLiveTheme\Schema;
use FilamentLiveTheme\Theme;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class ThemeTest extends TestCase
{
    public function test_colours_only_apply_to_the_mode_they_were_picked_in(): void
    {
        $css = Theme::from(['styles' => ['sidebar' => ['base' => ['light' => ['background' => '#112233']]]]])->toCss();

        $this->assertStringContainsString(':where(html:not(.dark)) .fi-sidebar{background-color:#112233;', $css);
        $this->assertStringNotContainsString('html.dark', $css);
    }

    #[DataProvider('invalidValues')]
    public function test_invalid_values_are_dropped(string $component, string $state, string $mode, string $property, mixed $value): void
    {
        $theme = Theme::from(['styles' => [$component => [$state => [$mode => [$property => $value]]]]]);

        $this->assertTrue($theme->isEmpty());
        $this->assertSame('', $theme->toCss());
    }

    /**
     * @return array<string, array{string, string, string, string, mixed}>
     */
    public static function invalidValues(): array
    {
        return [
            'css injection' => ['sidebar', 'base', 'light', 'background', '#112233;}body{display:none'],
            'trailing newline' => ['sidebar', 'base', 'light', 'background', "#112233\n"],
            'array value' => ['sidebar', 'base', 'light', 'background', ['#112233']],
            'number out of range' => ['card', 'base', 'shared', 'radius', 9999],
            'numeric string' => ['card', 'base', 'shared', 'radius', '10'],
            'unknown option' => ['card', 'base', 'shared', 'shadow', 'url(evil)'],
            'unknown component' => ['nope', 'base', 'light', 'background', '#112233'],
            'unknown property' => ['card', 'base', 'light', 'nope', '#112233'],
            'colour in the shared bucket' => ['sidebar', 'base', 'shared', 'background', '#112233'],
            'property not available on hover' => ['nav-item', 'hover', 'shared', 'radius', 4],
        ];
    }

    public function test_buttons_get_an_automatic_hover_colour_unless_one_is_chosen(): void
    {
        $base = ['light' => ['background' => '#112233']];
        $hover = ['light' => ['background' => '#445566']];

        $automatic = Theme::from(['styles' => ['button-primary' => ['base' => $base]]])->toCss();
        $chosen = Theme::from(['styles' => ['button-primary' => ['hover' => $hover]]])->toCss();

        $this->assertStringContainsString(':hover{background-color:color-mix(in oklab, #112233 88%, black)', $automatic);
        $this->assertStringContainsString(':hover{background-color:#445566', $chosen);
        $this->assertStringNotContainsString('color-mix', $chosen);
    }

    public function test_button_text_stays_readable_unless_a_text_colour_is_chosen(): void
    {
        $button = '.fi-btn.fi-color-primary:not(.fi-outlined)';
        $css = Theme::from(['styles' => [
            'global' => ['base' => ['shared' => ['accent' => '#ffcc00']]],
            'button-primary' => ['base' => ['light' => ['background' => '#7c3aed', 'color' => '#abcdef']]],
        ]])->toCss();

        $this->assertStringContainsString('color:var(--lt-button-primary-text, oklch(from #7c3aed ', $css);
        $this->assertStringContainsString("{$button}{color:#abcdef;--lt-button-primary-text:#abcdef;}", $css);
        // The accent colour must not take over the chosen text colour, not even on hover.
        $this->assertStringNotContainsString(';color:oklch(', $css);
    }

    #[DataProvider('customCss')]
    public function test_only_custom_css_that_loads_nothing_is_safe(string $css, bool $isSafe): void
    {
        $this->assertSame($isSafe, Theme::isSafeCss($css));

        $node = (new ExecutableFinder)->find('node');

        if ($node === null) {
            $this->markTestSkipped('Node is needed to compare with the live preview.');
        }

        $process = new Process([$node, '-e', <<<'JS'
            require(process.argv[1])
            process.stdout.write(String(globalThis.LiveThemeCompiler.isSafeCss(require('fs').readFileSync(0, 'utf8'))))
            JS, __DIR__.'/../resources/js/compiler.js']);
        $process->setInput($css)->mustRun();

        $this->assertSame($isSafe ? 'true' : 'false', $process->getOutput());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function customCss(): array
    {
        return [
            'plain rules' => ['.fi-logo::before{content:"\201C";letter-spacing:3px}', true],
            'gradient' => ['.a{background-image:linear-gradient(red,blue)}', true],
            'emoji and escaped class' => ['.md\:p-2::after{content:"\1F600 ✓"}', true],
            'url' => ['a{background:url(//example.com)}', false],
            'uppercase' => ['a{background:URL(//example.com)}', false],
            'import' => ['@import "//example.com";', false],
            'image-set' => ['a{background:-webkit-image-set("//example.com" 1x)}', false],
            'src' => ['a{background:src("//example.com")}', false],
            'escaped letter' => ['a{background:\75 rl(//example.com)}', false],
            'escaped with zeros' => ['a{background:\000075rl(//example.com)}', false],
            'escaped with a line break' => ["a{background:\\75\r\nrl(//example.com)}", false],
            'simple escape' => ['a{background:u\rl(//example.com)}', false],
            'escaped import' => ['@\69mport "//example.com";', false],
        ];
    }

    public function test_custom_css_cannot_close_the_style_tag(): void
    {
        $this->assertStringNotContainsStringIgnoringCase('</style', Theme::from(['customCss' => 'a{}</STYLE><script>'])->toCss());
    }

    public function test_only_downloadable_fonts_are_requested(): void
    {
        $theme = fn (string $font): Theme => Theme::from(['styles' => ['global' => ['base' => ['shared' => ['font' => $font]]]]]);

        $this->assertNull($theme('System')->fontsUrl());
        $this->assertStringContainsString('dm-sans:400', (string) $theme('DM Sans')->fontsUrl());
    }

    #[DataProvider('starterThemes')]
    public function test_starter_themes_contain_only_valid_settings(string $path): void
    {
        $preset = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);

        $this->assertEquals($preset['styles'], Theme::from($preset)->styles);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function starterThemes(): array
    {
        $paths = glob(__DIR__.'/../resources/themes/*.json') ?: [];

        return array_combine(array_map(basename(...), $paths), array_map(fn (string $path): array => [$path], $paths));
    }

    /**
     * The live preview must look exactly like what gets published, so set every property there is.
     */
    public function test_the_live_preview_compiles_the_same_css_as_the_server(): void
    {
        $node = (new ExecutableFinder)->find('node') ?? $this->markTestSkipped('Node.js is not installed.');
        $styles = [];

        foreach (Schema::components() as $id => $component) {
            foreach (array_keys($component['selectors']) as $state) {
                foreach ($component['properties'] as $propertyId => $property) {
                    $value = match ($property['type']) {
                        'color' => '#1a2b3c80',
                        'number' => round($property['min'] + $property['step'], 3),
                        default => array_key_last($property['values']),
                    };

                    foreach (['shared', 'light', 'dark'] as $mode) {
                        $styles[$id][$state][$mode][$propertyId] = $value;
                    }
                }
            }
        }

        $data = ['styles' => $styles, 'customCss' => 'a{color:red}</style>$&'];
        $schema = ['states' => Schema::STATES, 'components' => Schema::components(), 'fonts' => Schema::FONTS];

        $process = new Process([$node, '-e', <<<'JS'
            require(process.argv[1])
            const { schema, data } = JSON.parse(require('fs').readFileSync(0, 'utf8'))
            const { clean, compile, fontsUrl } = globalThis.LiveThemeCompiler
            const theme = clean(schema, data)
            process.stdout.write(JSON.stringify({ css: compile(schema, theme), fonts: fontsUrl(schema, theme) }))
            JS, __DIR__.'/../resources/js/compiler.js']);
        $process->setInput(json_encode(compact('schema', 'data'), JSON_THROW_ON_ERROR));
        $process->mustRun();

        $theme = Theme::from($data);
        $preview = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame($theme->toCss(), $preview['css']);
        $this->assertSame($theme->fontsUrl(), $preview['fonts']);
    }
}
