<?php

namespace Tests\Feature;

use App\Client\Portal\PortalPanelProvider;
use Filament\Facades\Filament;
use Tests\TestCase;

/** Filament's own colours in both panels, and a client's `primary` laid over the theme's accent tokens. */
class PanelColoursTest extends TestCase
{
    public function test_both_panels_lead_with_the_new_accent(): void
    {
        foreach (['admin', PortalPanelProvider::ID] as $panel) {
            $colors = Filament::getPanel($panel)->getColors();
            $this->assertSame('#4467d3', $colors['primary'], $panel);
            $this->assertSame('#4467d3', $colors['info'], $panel);
        }
    }

    public function test_a_clients_own_primary_drives_the_accent_in_light_and_in_dark(): void
    {
        config(['client.theme.colors.primary' => '#0a7f62']);
        $html = view('filament.shell.head')->render();

        $light = $this->rule($html, ':root:not(.dark)');
        $this->assertStringContainsString('--ae-accent: #0a7f62;', $light);
        $this->assertStringContainsString('--ae-accent-fill: #0a7f62;', $light);
        $this->assertStringContainsString('--ae-accent-strong: color-mix(in oklab, #0a7f62 84%, black);', $light);
        $this->assertStringContainsString('--ae-accent-soft: color-mix(in oklab, #0a7f62 12%, var(--ae-surface));', $light);
        $this->assertStringContainsString('--ae-focus-ring: color-mix(in oklab, #0a7f62 22%, var(--ae-surface));', $light);
        $this->assertStringContainsString('--ae-info-bg: var(--ae-accent-soft);', $light);
        $this->assertStringContainsString('--ae-info-fg: #0a7f62;', $light);
        $this->assertStringContainsString('--ae-tab-edge: color-mix(in oklab, #0a7f62 33%, var(--ae-surface));', $light);
        $this->assertStringContainsString('0 2px 6px color-mix(in oklab, #0a7f62 35%, transparent);', $light);

        $dark = $this->rule($html, ':root.dark');
        $this->assertStringContainsString('--ae-accent: color-mix(in oklab, #0a7f62 55%, white);', $dark);
        $this->assertStringContainsString('--ae-accent-fill: #0a7f62;', $dark);
        $this->assertStringContainsString('--ae-accent-strong: color-mix(in oklab, #0a7f62 95%, white);', $dark);
        $this->assertStringContainsString('--ae-accent-soft: color-mix(in oklab, #0a7f62 25%, var(--ae-canvas));', $dark);
        $this->assertStringContainsString('--ae-focus-ring: color-mix(in oklab, #0a7f62 40%, var(--ae-canvas));', $dark);
        $this->assertStringContainsString('--ae-info-bg: var(--ae-accent-soft);', $dark);
        $this->assertStringContainsString('--ae-info-fg: var(--ae-accent);', $dark);
        $this->assertStringContainsString('--ae-tab-edge: color-mix(in oklab, #0a7f62 45%, var(--ae-canvas));', $dark);
        $this->assertStringNotContainsString('--ae-shadow-btn', $dark, 'the shadow under a button is black in dark, whatever the accent');

        $this->assertStringNotContainsString('#0f1219', $html);
        $this->assertStringNotContainsString('#2f5bea', $html);
    }

    public function test_without_a_client_primary_the_theme_tokens_stand_as_they_are(): void
    {
        config(['client.theme.colors' => []]);
        $html = view('filament.shell.head')->render();

        $this->assertStringNotContainsString('<style', $html);
        $this->assertStringNotContainsString('--ae-', $html);
    }

    /** The declarations of one rule of the rendered style block. */
    private function rule(string $html, string $selector): string
    {
        $this->assertSame(1, preg_match('/'.preg_quote($selector, '/').' \{([^}]*)\}/', $html, $found), "No {$selector} rule");

        return $found[1];
    }
}
