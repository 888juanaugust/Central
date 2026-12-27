<?php

namespace Tests\Feature\Client\Site;

use PHPUnit\Framework\TestCase;

/** The site and the guide hold no token that went away, and the guide repeats the panel's light values. */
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

    /** A stylesheet without its comments. */
    private function css(string $file): string
    {
        return (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(dirname(__DIR__, 4).'/'.$file));
    }
}
