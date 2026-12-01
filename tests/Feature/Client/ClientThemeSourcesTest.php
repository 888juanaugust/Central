<?php

namespace Tests\Feature\Client;

use PHPUnit\Framework\TestCase;

/** The panel theme is compiled from the files it names; Central's screens and views must be among them, or their utility classes never exist. */
class ClientThemeSourcesTest extends TestCase
{
    public function test_the_panel_theme_scans_centrals_screens_and_views(): void
    {
        $theme = (string) file_get_contents(dirname(__DIR__, 3).'/resources/css/filament/admin/theme.css');

        $this->assertStringContainsString("@source '../../../../app/Client/**/*.php';", $theme);
        $this->assertStringContainsString("@source '../../../../resources/views/client/**/*';", $theme);
    }
}
