<?php

namespace Tests\Feature;

use PHPUnit\Framework\TestCase;

/**
 * A form's icon tabs stand down its left side in a narrow column. On a phone
 * they run across the top, every icon in view. The column's rules single out
 * the tabs without names, so the phone's must too: a plainer selector loses to
 * them wherever it stands, and the row stays as narrow as the column.
 */
class ThemeFormTabsTest extends TestCase
{
    private const ICON_TABS = '.fi-sc-tabs.fi-vertical:not(.ae-tabs-labelled) > .fi-tabs';

    public function test_on_a_phone_the_icon_tabs_leave_the_width_of_the_column(): void
    {
        [$wide, $phone] = $this->rules();

        $this->assertStringContainsString('width: var(--ae-side-tabs-width)', $wide[self::ICON_TABS] ?? '');
        $this->assertStringContainsString('flex: none', $phone[self::ICON_TABS] ?? '');
        $this->assertStringContainsString('width: auto', $phone[self::ICON_TABS] ?? '');
    }

    public function test_on_a_phone_the_icon_tabs_wrap_and_keep_their_size(): void
    {
        [, $phone] = $this->rules();

        $this->assertStringContainsString('flex-wrap: wrap', $phone[self::ICON_TABS] ?? '');
        $this->assertStringContainsString('flex: none', $phone['.fi-sc-tabs.fi-vertical > .fi-tabs .fi-tabs-item'] ?? '');
    }

    /** @return array{0: array<string, string>, 1: array<string, string>} the declarations by selector: outside the phone's block, and in it */
    private function rules(): array
    {
        $css = (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/filament/admin/theme.css'));
        $phone = '/^@media \(max-width: 639\.98px\) \{(.*?)^\}/ms';
        preg_match_all($phone, $css, $blocks);

        return [$this->declarations((string) preg_replace($phone, '', $css)), $this->declarations(implode("\n", $blocks[1]))];
    }

    /** @return array<string, string> */
    private function declarations(string $css): array
    {
        preg_match_all('/([^{};]+)\{([^{}]*)\}/', $css, $rules, PREG_SET_ORDER);
        $found = [];
        foreach ($rules as [, $selector, $body]) {
            $found[trim($selector)] = ($found[trim($selector)] ?? '').$body;
        }

        return $found;
    }
}
