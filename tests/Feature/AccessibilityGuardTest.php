<?php

namespace Tests\Feature;

use App\Filament\Resources\Sales\SalesInvoices\Pages\ListSalesInvoices;
use FilesystemIterator;
use Livewire\Livewire;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * What `npm run a11y` found once and must not find again: a line grid's fields keep their names, the filter button is
 * named after the count it shows, a select's clear button is a 24px target, and status text takes the status tokens.
 */
class AccessibilityGuardTest extends TestCase
{
    public function test_the_filter_button_is_named_after_the_count_it_shows(): void
    {
        $this->seed();
        $this->enableAllModules();
        $this->actingAsAdmin();

        Livewire::test(ListSalesInvoices::class)
            ->assertSeeHtml('aria-label="'.e(__(':count active filter(s)', ['count' => 0])).'"')
            ->filterTable('is_printed')
            ->assertSeeHtml('aria-label="'.e(__(':count active filter(s)', ['count' => 1])).'"');
    }

    /** Filament hides a line grid's labels with display: none, which unnames the fields; the theme only puts them out of sight. */
    public function test_a_line_grids_labels_are_out_of_sight_not_gone(): void
    {
        $this->assertMatchesRegularExpression(
            '/@container \(min-width: 36rem\) \{\s*\.fi-fo-table-repeater > table > tbody > tr > td \.fi-fo-field-label-content \{[^}]*display: block;[^}]*clip-path: inset\(50%\);/',
            $this->theme(),
        );
    }

    public function test_a_selects_clear_button_is_a_24px_target(): void
    {
        $this->assertMatchesRegularExpression(
            '/\.fi-select-input \.fi-select-input-value-remove-btn \{[^}]*width: 1\.5rem;\s*height: 1\.5rem;/',
            $this->theme(),
        );
    }

    /** The 600 shades read under 4.5:1 on white. Status text takes `ae-text-success`, `ae-text-warning` or `ae-text-danger`; an icon may keep its shade. */
    public function test_no_view_writes_status_text_in_a_600_shade(): void
    {
        $root = dirname(__DIR__, 2);
        $found = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/resources/views', FilesystemIterator::SKIP_DOTS)) as $file) {
            foreach (file($file->getPathname()) ?: [] as $number => $line) {
                if (preg_match('/\btext-(success|warning|danger)-600\b/', $line) === 1 && ! str_contains($line, '<x-filament::icon')) {
                    $found[] = substr($file->getPathname(), strlen($root) + 1).':'.($number + 1);
                }
            }
        }

        $this->assertSame([], $found);
    }

    public function test_status_text_takes_the_status_tokens(): void
    {
        foreach (['success', 'warning', 'danger'] as $status) {
            $this->assertMatchesRegularExpression(
                '/\.ae-text-'.$status.',\s*\.fi-ta-text-item\.fi-color-'.$status.',\s*\.fi-in-text-item\.fi-color-'.$status.' \{\s*color: var\(--ae-'.$status.'-fg\);/',
                $this->theme(),
            );
        }
    }

    /** The status tokens were tuned for a badge's ground; as plain text they stand on a card, the canvas and a hovered or selected row. */
    public function test_status_text_reads_on_every_ground_in_both_themes(): void
    {
        foreach (['light' => [':root'], 'dark' => [':root', '\.dark']] as $theme => $blocks) {
            $tokens = [];
            foreach ($blocks as $selector) {
                $this->assertSame(1, preg_match('/^'.$selector.' \{(.*?)^\}/ms', $this->theme(), $block), "No {$selector} block");
                preg_match_all('/(--ae-[a-z0-9-]+)\s*:\s*(#[0-9a-f]{6})\s*;/i', $block[1], $declarations, PREG_SET_ORDER);
                $tokens = array_merge($tokens, array_column($declarations, 2, 1));
            }

            foreach (['success', 'warning', 'danger'] as $status) {
                foreach (['--ae-surface', '--ae-canvas', '--ae-accent-soft'] as $ground) {
                    $lights = [$this->luminance($tokens["--ae-{$status}-fg"]), $this->luminance($tokens[$ground])];
                    $this->assertGreaterThanOrEqual(4.5, (max($lights) + 0.05) / (min($lights) + 0.05), "--ae-{$status}-fg on {$ground}, {$theme}");
                }
            }
        }
    }

    /** The WCAG relative luminance of a `#rrggbb` colour. */
    private function luminance(string $hex): float
    {
        [$red, $green, $blue] = array_map(function (string $channel): float {
            $share = hexdec($channel) / 255;

            return $share <= 0.04045 ? $share / 12.92 : (($share + 0.055) / 1.055) ** 2.4;
        }, str_split(ltrim($hex, '#'), 2));

        return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
    }

    /** The panel's stylesheet without its comments. */
    private function theme(): string
    {
        return (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/filament/admin/theme.css'));
    }
}
