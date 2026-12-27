<?php

namespace Tests\Feature\Client\Site;

use Tests\TestCase;

/** The Kardus look: Archivo from the bundled package, colours of the site's own, and on every page the menu lying over a first carton. */
class SiteLookTest extends TestCase
{
    private const PAGES = ['/', '/tentang-kami', '/mitra', '/rencana-pengembangan', '/kontak', '/masuk', '/kebijakan-privasi', '/syarat-penjualan'];

    public function test_the_site_takes_archivo_from_the_bundled_package_and_no_other_typeface(): void
    {
        $css = $this->css();

        $this->assertStringContainsString("@import '@fontsource-variable/archivo/wdth.css'", $css);
        $this->assertStringNotContainsStringIgnoringCase('geist', $css);
        $this->assertDoesNotMatchRegularExpression('/@import\s+url\(/', $css);
        $this->assertDoesNotMatchRegularExpression('/fonts\.(googleapis|gstatic)/', $css);
    }

    public function test_the_site_has_its_own_colours_and_shares_only_the_motion_tokens(): void
    {
        $css = $this->css();

        $this->assertStringNotContainsString('--ae-', $css);
        $this->assertMatchesRegularExpression('/--site-blue:\s*#073185;/', $css);
        $this->assertMatchesRegularExpression('/--site-wa:\s*#25d366;/', $css);
        $this->assertSame(1, preg_match('/@media \(prefers-color-scheme: dark\) \{\s*:root \{([^}]*)\}/', $css, $dark), 'No dark set of tokens');
        $this->assertStringContainsString('--site-board:', $dark[1]);
    }

    public function test_every_page_lays_the_menu_over_a_first_carton(): void
    {
        foreach (self::PAGES as $path) {
            $html = $this->get($path)->assertOk()->getContent();

            $this->assertStringContainsString('<header class="site-top"', $html, $path);
            $this->assertSame(1, substr_count($html, '<h1'), "{$path} has one heading of the first rank");

            $main = substr($html, (int) strpos($html, '<main'));
            $this->assertSame(1, preg_match('/<section\b[^>]*class="([^"]*)"/', $main, $first), "{$path} opens on a section");
            $this->assertContains('site-first', explode(' ', $first[1]), $path);
            $this->assertContains('site-box--blue', explode(' ', $first[1]), $path);
        }
    }

    public function test_the_footer_carries_every_page_and_both_legal_pages(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $footer = substr($html, (int) strpos($html, '<footer class="site-foot"'));

        $this->assertStringStartsWith('<footer class="site-foot"', $footer);
        foreach (['site.about', 'site.partners', 'site.roadmap', 'site.contact', 'site.privacy', 'site.terms'] as $route) {
            $this->assertStringContainsString('href="'.route($route).'"', $footer, $route);
        }
    }

    /** The site's stylesheet without its comments. */
    private function css(): string
    {
        return (string) preg_replace('~/\*.*?\*/~s', '', (string) file_get_contents(base_path('resources/css/site.css')));
    }
}
