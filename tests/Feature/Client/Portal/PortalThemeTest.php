<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Portal;

use PHPUnit\Framework\TestCase;

/** The portal's stylesheet: tokens only, its shell rules inside the portal alone, still under reduced motion and white on paper. */
class PortalThemeTest extends TestCase
{
    private const MARKER = "The portal's shell";

    public function test_the_portal_theme_holds_no_raw_colour(): void
    {
        // Tailwind's empty ring is the one "#0000" allowed: it is how a ring is switched off, not a colour.
        $css = str_replace('--tw-ring-shadow: 0 0 #0000;', '', $this->withoutComments($this->css()));

        $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b/', $css);
        $this->assertDoesNotMatchRegularExpression('/\brgba?\(/', $css);
    }

    public function test_the_shell_rules_reach_the_portal_alone(): void
    {
        $marker = strpos($this->css(), self::MARKER);
        $this->assertNotFalse($marker, 'The marker comment of the shell block is gone.');

        // From the end of the marker comment on: what came before it is not the shell's.
        $block = substr($this->css(), (int) strpos($this->css(), '*/', $marker) + 2);
        $selectors = $this->selectors($this->withoutComments($block));

        $this->assertGreaterThan(50, count($selectors));
        foreach ($selectors as $selector) {
            $this->assertMatchesRegularExpression('/^(\.dark )?\.fi-panel-portal(?![\w-])/', $selector, "Not scoped to the portal: {$selector}");
        }
    }

    public function test_the_band_stands_still_and_does_not_print(): void
    {
        $this->assertMatchesRegularExpression('/@media \(prefers-reduced-motion: reduce\)/', $this->css());
        $this->assertMatchesRegularExpression('/@media print\s*\{[^}]*\.fi-panel-portal/s', $this->css());
        $this->assertStringContainsString('var(--ae-band)', $this->css());
    }

    private function css(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 4).'/resources/css/filament/portal/theme.css');
    }

    private function withoutComments(string $css): string
    {
        return (string) preg_replace('#/\*.*?\*/#s', '', $css);
    }

    /**
     * Every selector of every style rule, those inside an at-rule included. A comma inside :is() or :has() does not
     * part two selectors.
     *
     * @return list<string>
     */
    private function selectors(string $css): array
    {
        $selectors = [];
        preg_match_all('/([^{};]+)\{/', $css, $preludes);

        foreach ($preludes[1] as $prelude) {
            $prelude = trim((string) preg_replace('/\s+/', ' ', $prelude));
            if (str_starts_with($prelude, '@')) {
                continue;
            }
            foreach (preg_split('/,(?![^()]*(?:\([^()]*\)[^()]*)*\))/', $prelude) ?: [] as $selector) {
                $selectors[] = trim($selector);
            }
        }

        return $selectors;
    }
}
