<?php

namespace Tests\Feature;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/** The panel's colour pairs keep their contrast in both themes: the `:root` block is light, the `.dark` block laid over it is dark. */
class ThemeContrastTest extends TestCase
{
    /** @return iterable<string, array{string, string, float, 3?: string}> foreground token, ground token, least ratio, token the ground is laid over */
    public static function pairs(): iterable
    {
        yield 'ink on canvas' => ['--ae-ink', '--ae-canvas', 4.5];
        yield 'ink on surface' => ['--ae-ink', '--ae-surface', 4.5];
        yield 'ink on a sunken row' => ['--ae-ink', '--ae-surface-sunken', 4.5];
        yield 'second ink on surface' => ['--ae-ink-2', '--ae-surface', 4.5];
        yield 'muted on canvas' => ['--ae-muted', '--ae-canvas', 4.5];
        yield 'muted on surface' => ['--ae-muted', '--ae-surface', 4.5];
        yield 'muted on sunken' => ['--ae-muted', '--ae-surface-sunken', 4.5];
        yield 'muted on a hovered or selected row' => ['--ae-muted', '--ae-accent-soft', 4.5];
        yield 'placeholder on surface' => ['--ae-placeholder', '--ae-surface', 4.5];
        yield 'accent on surface' => ['--ae-accent', '--ae-surface', 4.5];
        yield 'accent on canvas' => ['--ae-accent', '--ae-canvas', 4.5];
        yield 'accent on its soft ground' => ['--ae-accent', '--ae-accent-soft', 4.5];
        yield 'text on a primary button' => ['--ae-on-accent', '--ae-accent-fill', 4.5];
        yield 'text on a primary button under the pointer' => ['--ae-on-accent', '--ae-accent-strong', 4.5];
        yield 'text on the band' => ['--ae-on-band', '--ae-band', 4.5];
        yield 'second text on the band' => ['--ae-on-band-muted', '--ae-band', 4.5];
        yield 'placeholder in the band field' => ['--ae-on-band-muted', '--ae-band-field', 4.5, '--ae-band'];
        yield 'the count on the bell' => ['--ae-on-accent', '--ae-danger-fill', 4.5];
        foreach (['success', 'warning', 'danger', 'info', 'neutral'] as $status) {
            yield "{$status} badge" => ["--ae-{$status}-fg", "--ae-{$status}-bg", 4.5];
        }
        foreach (['teal', 'orange', 'violet', 'green', 'pink', 'blue', 'amber', 'indigo', 'red', 'purple'] as $hue) {
            yield "{$hue} icon on its ground" => ["--ae-hue-{$hue}", "--ae-hue-{$hue}-soft", 3.0];
            yield "initials on the {$hue} ground" => ['--ae-ink-2', "--ae-hue-{$hue}-soft", 4.5];
        }
    }

    #[DataProvider('pairs')]
    public function test_a_pair_reads_in_both_themes(string $fg, string $bg, float $least, ?string $under = null): void
    {
        foreach (['light', 'dark'] as $theme) {
            $this->assertGreaterThanOrEqual($least, $this->ratio($theme, $fg, $bg, $under), "{$fg} on {$bg}, {$theme}");
        }
    }

    public function test_the_rail_colours_and_the_tab_line_are_gone(): void
    {
        $css = file_get_contents(dirname(__DIR__, 2).'/resources/css/filament/admin/theme.css');
        foreach (['--ae-rail-bg', '--ae-rail-icon', '--ae-rail-hover', '--ae-tabstrip-line'] as $gone) {
            $this->assertStringNotContainsString($gone, $css);
        }
    }

    /** Filament's gray-500 falls under 4.5:1 on a hovered row and on the dark surface: that text takes the muted token instead. */
    public function test_a_table_description_and_grey_page_text_are_muted(): void
    {
        $css = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/filament/admin/theme.css'));
        preg_match_all('/([^{};]+)\{\s*color:\s*var\(--ae-muted\);\s*\}/', $css, $rules);
        $selectors = implode(',', $rules[1]);

        $this->assertStringContainsString('.fi-main .fi-ta-text-description', $selectors);
        $this->assertStringContainsString('.fi-main .text-gray-500', $selectors);
    }

    /** A fixed white or palette shade does not follow the theme: the calendar's grounds, text, lines and labels are tokens. */
    public function test_the_calendar_takes_its_colours_from_the_tokens(): void
    {
        $fixed = '/(?<![\w-])(?:bg|text|ring|divide|border)-(?:white|black|[a-z]+-\d{2,3})(?![\w-])/';

        foreach ($this->calendarSources() as $where => $source) {
            preg_match_all($fixed, $source, $found);
            $this->assertSame([], array_values(array_unique($found[0])), "A fixed colour in {$where}");
        }
    }

    /** A label's ground is a hue's soft tone; its text is ink in light and the hue itself in dark. */
    public function test_a_calendar_label_reads_on_its_hue(): void
    {
        preg_match_all('/bg-\(--ae-hue-([a-z]+)-soft\) text-\(--ae-ink\) dark:text-\(--ae-hue-\1\)/', implode("\n", $this->calendarSources()), $labels);
        $hues = array_values(array_unique($labels[1]));
        $this->assertNotEmpty($hues, 'No calendar label takes a hue');

        foreach ($hues as $hue) {
            $this->assertGreaterThanOrEqual(4.5, $this->ratio('light', '--ae-ink', "--ae-hue-{$hue}-soft", null), "ink on {$hue}, light");
            $this->assertGreaterThanOrEqual(4.5, $this->ratio('dark', "--ae-hue-{$hue}", "--ae-hue-{$hue}-soft", null), "{$hue} on its ground, dark");
        }
    }

    /** The workspace's bar is the navy band: the open company's name beside the breadcrumb takes the band's ink and edge, not the page's. */
    public function test_the_open_companys_name_takes_the_bands_ink_in_the_workspace(): void
    {
        $css = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/filament/admin/theme.css'));
        $this->assertSame(1, preg_match('/\.fi-body:has\(\.ae-workspace\) \.fi-topbar \.ae-company-name\s*\{([^}]*)\}/', $css, $rule), 'No rule for the company name on the band');

        $this->assertMatchesRegularExpression('/(?<![\w-])color:\s*var\(--ae-on-band(?:-muted)?\);/', $rule[1]);
        $this->assertStringContainsString('border-inline-start-color: var(--ae-band-edge);', $rule[1]);
    }

    /** @return array<string, string> the calendar's view, and the line of every module that adds a kind with its colour */
    private function calendarSources(): array
    {
        $root = dirname(__DIR__, 2);
        $view = 'resources/views/filament/pages/company/calendar.blade.php';
        $sources = [$view => (string) file_get_contents("{$root}/{$view}")];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/app", FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $lines = preg_grep('/CalendarFeed::extend\(/', (array) file($file->getPathname()));
            if ($lines !== [] && $lines !== false) {
                $sources[substr($file->getPathname(), strlen($root) + 1)] = implode('', $lines);
            }
        }

        return $sources;
    }

    /** The WCAG contrast ratio of two tokens of a theme. */
    private function ratio(string $theme, string $fg, string $bg, ?string $under): float
    {
        $tokens = $this->tokens($theme);
        $ground = $this->colour($tokens, $bg);
        if ($under !== null) {
            $ground = $this->over($ground, $this->colour($tokens, $under));
        }

        $lighter = $this->luminance($this->colour($tokens, $fg));
        $darker = $this->luminance($ground);
        if ($lighter < $darker) {
            [$lighter, $darker] = [$darker, $lighter];
        }

        return ($lighter + 0.05) / ($darker + 0.05);
    }

    /** @return array<string, string> */
    private function tokens(string $theme): array
    {
        $css = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/filament/admin/theme.css'));
        $tokens = [];

        foreach ($theme === 'dark' ? [':root', '\.dark'] : [':root'] as $selector) {
            $this->assertSame(1, preg_match('/^'.$selector.' \{(.*?)^\}/ms', $css, $block), "No {$selector} block");
            preg_match_all('/(--ae-[a-z0-9-]+)\s*:\s*([^;]+);/', $block[1], $declarations, PREG_SET_ORDER);
            foreach ($declarations as [, $name, $value]) {
                $tokens[$name] = trim($value);
            }
        }

        return $tokens;
    }

    /**
     * A token's colour: `#rrggbb`, `rgb(r g b / a)`, or a `var()` of one of those.
     *
     * @param  array<string, string>  $tokens
     * @return array{float, float, float, float} red, green, blue (0 to 255) and alpha
     */
    private function colour(array $tokens, string $token): array
    {
        $this->assertArrayHasKey($token, $tokens, "{$token} is not set");
        $value = $tokens[$token];
        if (preg_match('/^var\((--[a-z0-9-]+)\)$/', $value, $reference) === 1) {
            $this->assertArrayHasKey($reference[1], $tokens, "{$reference[1]} is not set");
            $value = $tokens[$reference[1]];
        }

        if (preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $value, $hex) === 1) {
            return [(float) hexdec($hex[1]), (float) hexdec($hex[2]), (float) hexdec($hex[3]), 1.0];
        }

        $this->assertSame(1, preg_match('~^rgb\((\d+) (\d+) (\d+) / ([\d.]+)\)$~', $value, $rgb), "{$token} is not a plain colour: {$value}");

        return [(float) $rgb[1], (float) $rgb[2], (float) $rgb[3], (float) $rgb[4]];
    }

    /**
     * A translucent colour composited over an opaque one.
     *
     * @param  array{float, float, float, float}  $top
     * @param  array{float, float, float, float}  $bottom
     * @return array{float, float, float, float}
     */
    private function over(array $top, array $bottom): array
    {
        $mix = fn (int $channel): float => $top[$channel] * $top[3] + $bottom[$channel] * (1 - $top[3]);

        return [$mix(0), $mix(1), $mix(2), 1.0];
    }

    /** @param array{float, float, float, float} $colour */
    private function luminance(array $colour): float
    {
        $this->assertSame(1.0, $colour[3], 'A translucent colour needs the token it is laid over');

        [$red, $green, $blue] = array_map(function (float $channel): float {
            $share = $channel / 255;

            return $share <= 0.04045 ? $share / 12.92 : (($share + 0.055) / 1.055) ** 2.4;
        }, array_slice($colour, 0, 3));

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }
}
