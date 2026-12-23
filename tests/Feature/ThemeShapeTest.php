<?php

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;

/** Corners are three to five pixels; only a shape that is round by nature (a radio, a switch, a spinner, a status dot) is round. */
class ThemeShapeTest extends TestCase
{
    private const PANEL = 'resources/css/filament/admin/theme.css';

    public function test_the_corner_scale(): void
    {
        $light = $this->tokens(self::PANEL);
        $this->assertSame(['5px', '4px', '3px', '999px'], [$light['--ae-radius'], $light['--ae-radius-md'], $light['--ae-radius-sm'], $light['--ae-radius-full']]);
        $this->assertSame(
            ['2px', '3px', '3px', '4px', '5px', '5px', '5px'],
            array_map(fn (string $step) => $light["--radius-{$step}"], ['xs', 'sm', 'md', 'lg', 'xl', '2xl', '3xl']),
        );
    }

    public function test_only_shapes_round_by_nature_are_round(): void
    {
        $this->assertSame(['.fi-badge.fi-color::before'], $this->roundSelectors(self::PANEL));
    }

    /** @return array<string, string> the custom properties of a stylesheet's `:root` block */
    private function tokens(string $file): array
    {
        $this->assertSame(1, preg_match('/^:root \{(.*?)^\}/ms', $this->css($file), $block), "No :root block in {$file}");
        preg_match_all('/(--[a-z0-9-]+)\s*:\s*([^;]+);/', $block[1], $declarations, PREG_SET_ORDER);

        return array_map(trim(...), array_column($declarations, 2, 1));
    }

    /** @return list<string> the selector of every rule that draws a pill or a circle */
    private function roundSelectors(string $file): array
    {
        preg_match_all('/([^{};]+)\{([^{}]*)\}/', $this->css($file), $rules, PREG_SET_ORDER);
        $round = '/border-[a-z-]*radius\s*:[^;]*(var\(--ae-radius-full\)|(?<![\d.])(50%|999px|9999px))/';

        return array_values(array_map(
            fn (array $rule): string => trim($rule[1]),
            array_filter($rules, fn (array $rule): bool => preg_match($round, $rule[2]) === 1),
        ));
    }

    /** A stylesheet without its comments. */
    private function css(string $file): string
    {
        return (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(dirname(__DIR__, 2).'/'.$file));
    }
}
