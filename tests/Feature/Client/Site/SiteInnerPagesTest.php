<?php

namespace Tests\Feature\Client\Site;

use App\Client\Site\Copy;
use App\Client\Site\SiteSettings;
use Tests\TestCase;

/** The inner pages: a short first carton at the top, and on About the profile beside the company's details. */
class SiteInnerPagesTest extends TestCase
{
    public function test_every_inner_page_opens_on_a_short_carton_with_the_handling_marks(): void
    {
        foreach (['/tentang-kami', '/mitra', '/kontak', '/rencana-pengembangan', '/masuk', '/kebijakan-privasi', '/syarat-penjualan'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $head = substr($html, (int) strpos($html, '<section class="site-box site-box--blue site-first site-head">'));
            $head = substr($head, 0, (int) strpos($head, '</section>'));

            $this->assertStringContainsString('<h1 class="site-display">', $head, $path);
            $this->assertStringContainsString('class="site-marks"', $head, $path);
            $this->assertStringContainsString('site-tape--foot', $head, $path);
        }
    }

    public function test_the_legal_pages_say_when_they_took_effect_under_the_heading(): void
    {
        foreach (['/kebijakan-privasi', '/syarat-penjualan'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $head = substr($html, (int) strpos($html, 'site-head__words'));

            $this->assertStringContainsString('Berlaku sejak', substr($head, 0, (int) strpos($head, '</section>')), $path);
        }
    }

    public function test_about_holds_the_profile_beside_the_company_details_and_each_category_once(): void
    {
        $html = $this->get('/tentang-kami')->assertOk()->getContent();

        $this->assertStringContainsString('class="site-profile__facts"', $html);
        $this->assertSame(count(Copy::records('categories')), substr_count($html, 'class="site-plate"'));
        $this->assertSame(count(Copy::records('steps')), substr_count($html, 'class="site-path__step"'));
        $this->assertStringContainsString('class="site-cta"', $html);
    }

    public function test_a_drawing_shown_twice_on_a_page_keeps_its_hatching_apart(): void
    {
        $html = $this->get('/tentang-kami')->assertOk()->getContent();

        preg_match_all('/<pattern id="([^"]+)"/', $html, $patterns);

        $this->assertGreaterThan(1, count($patterns[1]));
        $this->assertSame($patterns[1], array_values(array_unique($patterns[1])), 'an id repeated takes the first drawing\'s colour');
    }

    public function test_a_partner_carries_the_initials_of_its_first_two_words(): void
    {
        $this->partners([['name' => 'Karya Mitra Abadi', 'description' => 'Supplier', 'field' => 'Parts', 'country' => 'Indonesia', 'since' => '2021']]);

        $this->get('/mitra')->assertOk()
            ->assertSee('<span class="site-partner__tile" aria-hidden="true">KM</span>', false)
            ->assertSee('Karya Mitra Abadi')
            ->assertSee('class="site-cta"', false);
    }

    public function test_with_no_partner_the_page_says_so(): void
    {
        $this->partners([]);

        $this->get('/mitra')->assertOk()->assertSee('site-partners__empty', false);
    }

    public function test_the_first_question_stands_open_and_only_the_first(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(1, preg_match_all('/<details[^>]*\bopen\b/', $html));
    }

    /** @param list<array<string, string>> $partners */
    private function partners(array $partners): void
    {
        app(SiteSettings::class)->set('partners', $partners);
    }
}
