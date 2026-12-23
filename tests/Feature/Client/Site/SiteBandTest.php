<?php

namespace Tests\Feature\Client\Site;

use PHPUnit\Framework\TestCase;

/** The navy band: a primary button on it is inverted so that it still leads, and the site and the guide hold no old token. */
class SiteBandTest extends TestCase
{
    private const SITE = 'resources/css/site.css';

    private const PANEL = 'resources/css/filament/admin/theme.css';

    private const GUIDE = 'docs/guide/guide.css';

    private const GONE = ['--ae-rail-', '--ae-tabstrip-line', '--ae-tile-'];

    public function test_the_site_names_no_token_that_went_away(): void
    {
        foreach (self::GONE as $gone) {
            $this->assertStringNotContainsString($gone, $this->css(self::SITE));
        }
    }

    public function test_a_primary_button_on_the_band_is_inverted(): void
    {
        foreach (['.site-hero', '.site-page-hero--band'] as $band) {
            $rest = $this->rule(self::SITE, "{$band} .site-btn--primary");
            $this->assertStringContainsString('background: var(--ae-on-band)', $rest);
            $this->assertStringContainsString('color: var(--ae-band)', $rest);
            $this->assertStringContainsString('box-shadow: none', $rest);

            $hover = $this->rule(self::SITE, "{$band} .site-btn--primary:hover");
            $this->assertStringContainsString('background: color-mix(in oklab, var(--ae-on-band) 88%, var(--ae-band))', $hover);
        }
    }

    /** The second action on the band is an outline: its edge is a control's edge and needs 3:1 against the navy. */
    public function test_the_outline_buttons_edge_shows_on_the_band_in_both_themes(): void
    {
        $edge = $this->rule(self::SITE, '.site-hero .site-btn--secondary');
        $this->assertSame(1, preg_match('/border-color: color-mix\(in srgb, var\((--[a-z-]+)\) (\d+)%, transparent\)/', $edge, $mix), 'The edge is a mix of one token and nothing');
        [, $token, $percent] = $mix;

        $this->assertSame(1, preg_match('/@media \(prefers-color-scheme: dark\) \{\s*:root \{([^}]*)\}/', $this->css(self::SITE), $dark));
        preg_match_all('/(--ae-[a-z-]+)\s*:\s*(#[0-9a-f]{6});/i', $dark[1], $declarations, PREG_SET_ORDER);
        $light = $this->lightTokens(self::SITE);

        foreach (['light' => $light, 'dark' => array_merge($light, array_column($declarations, 2, 1))] as $theme => $tokens) {
            $band = $this->channels($tokens['--ae-band']);
            $over = array_map(fn (int $top, int $under): float => $top * $percent / 100 + $under * (1 - $percent / 100), $this->channels($tokens[$token]), $band);
            $this->assertGreaterThanOrEqual(3.0, ($this->luminance($over) + 0.05) / ($this->luminance($band) + 0.05), $theme);
        }
    }

    public function test_the_guide_names_no_token_that_went_away(): void
    {
        foreach (self::GONE as $gone) {
            $this->assertStringNotContainsString($gone, $this->css(self::GUIDE));
        }
    }

    public function test_the_guide_repeats_the_panels_light_values(): void
    {
        $panel = $this->lightTokens(self::PANEL);
        $shared = array_filter($this->lightTokens(self::GUIDE), fn (string $token): bool => str_starts_with($token, '--ae-'), ARRAY_FILTER_USE_KEY);

        $this->assertNotEmpty($shared);
        foreach ($shared as $token => $value) {
            $this->assertSame($panel[$token] ?? null, $value, $token);
        }
    }

    /** @return array<string, string> the custom properties of a stylesheet's first `:root` block */
    private function lightTokens(string $file): array
    {
        $this->assertSame(1, preg_match('/^:root \{(.*?)^\}/ms', $this->css($file), $block), "No :root block in {$file}");
        preg_match_all('/(--[a-z0-9-]+)\s*:\s*([^;]+);/', $block[1], $declarations, PREG_SET_ORDER);

        return array_map(trim(...), array_column($declarations, 2, 1));
    }

    /** The declarations of the rule whose selector list names the selector. */
    private function rule(string $file, string $selector): string
    {
        preg_match_all('/([^{};]+)\{([^{}]*)\}/', $this->css($file), $rules, PREG_SET_ORDER);
        foreach ($rules as [, $selectors, $declarations]) {
            if (in_array($selector, array_map(trim(...), explode(',', $selectors)), true)) {
                return $declarations;
            }
        }

        $this->fail("No rule for {$selector} in {$file}");
    }

    /** @return array{int, int, int} red, green and blue of `#rrggbb` */
    private function channels(string $hex): array
    {
        return array_map(hexdec(...), str_split(ltrim($hex, '#'), 2));
    }

    /** @param array<int, int|float> $channels */
    private function luminance(array $channels): float
    {
        [$red, $green, $blue] = array_map(fn (int|float $channel): float => $channel / 255 <= 0.04045 ? $channel / 255 / 12.92 : (($channel / 255 + 0.055) / 1.055) ** 2.4, $channels);

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }

    /** A stylesheet without its comments. */
    private function css(string $file): string
    {
        return (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(dirname(__DIR__, 4).'/'.$file));
    }
}
