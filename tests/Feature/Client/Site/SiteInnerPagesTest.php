<?php

namespace Tests\Feature\Client\Site;

use App\Client\Site\Copy;
use App\Client\Site\SiteSettings;
use App\Models\Company\Branch;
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

    public function test_about_holds_the_profile_beside_the_company_details_and_each_group_once(): void
    {
        $html = (string) $this->get('/tentang-kami')->assertOk()->getContent();
        $facts = $this->between($html, 'class="site-facts', '</dl>');
        $packing = $this->between($html, 'class="site-packing', '</section>');

        $this->assertStringContainsString(e(Copy::name()), $facts);
        foreach (Copy::list('brands') as $brand) {
            $this->assertStringContainsString($brand, $facts);
        }
        $groups = Copy::records('groups');
        $this->assertCount(8, $groups);
        foreach ($groups as $group) {
            $this->assertSame(1, substr_count($packing, '>'.e($group['name']).'<'), $group['name']);
        }
        $this->assertStringContainsString('Kampas rem', $packing);
        $this->assertSame(count(Copy::records('serves')), substr_count($html, 'class="site-addr site-paper"'));
        $this->assertSame(count(Copy::records('steps')), substr_count($html, 'class="site-steps__number"'));
        $this->assertStringContainsString('site-closing', $html);
    }

    public function test_a_partner_is_a_paper_slip_stamped_with_the_initials_of_its_first_two_words(): void
    {
        $this->partners([['name' => 'Karya Mitra Abadi', 'description' => 'Supplier', 'field' => 'Parts', 'country' => 'Indonesia', 'since' => '2021']]);

        $this->get('/mitra')->assertOk()
            ->assertSee('<span class="site-partner__stamp" aria-hidden="true">KM</span>', false)
            ->assertSee('class="site-partner site-paper"', false)
            ->assertSee('Karya Mitra Abadi')
            ->assertSee('site-closing', false);
    }

    public function test_the_roadmap_prints_each_item_on_one_sheet_with_its_status(): void
    {
        app(SiteSettings::class)->set('roadmap', [
            ['title' => ['id' => 'Portal pelanggan', 'en' => 'Customer portal'], 'description' => ['id' => 'Sudah berjalan.', 'en' => 'Live.'], 'status' => 'done'],
            ['title' => ['id' => 'Lacak kiriman', 'en' => 'Shipment tracking'], 'description' => ['id' => 'Sedang dibuat.', 'en' => 'Being built.'], 'status' => 'ongoing'],
            ['title' => ['id' => 'Katalog publik', 'en' => 'Public catalogue'], 'description' => ['id' => 'Nanti.', 'en' => 'Later.'], 'status' => 'whatever'],
        ]);

        $html = (string) $this->get('/rencana-pengembangan')->assertOk()->getContent();
        $sheet = $this->between($html, 'class="site-sheet', '</ol>');

        $this->assertSame(3, substr_count($sheet, 'class="site-sheet__row"'));
        $this->assertSame(1, preg_match('~site-tag--done">\s*Selesai\s*<.*?Portal pelanggan~s', $sheet));
        $this->assertSame(1, preg_match('~site-tag--ongoing">\s*Sedang berjalan\s*<.*?Lacak kiriman~s', $sheet));
        $this->assertSame(1, preg_match('~site-tag--planned">\s*Direncanakan\s*<.*?Katalog publik~s', $sheet), 'an unknown status reads as planned');
    }

    public function test_the_contact_page_puts_the_details_on_a_label_and_each_branch_on_a_slip(): void
    {
        Branch::query()->create(['name' => 'Jakarta', 'code' => 'JKT', 'used_all_user' => true, 'is_active' => true, 'is_default' => true, 'address' => 'Jl. Contoh No. 1']);
        Branch::query()->create(['name' => 'Surabaya', 'code' => 'SBY', 'used_all_user' => false, 'is_active' => true, 'phone_number' => '+62 31 555 0100']);
        config(['site.contact.whatsapp' => '+62 812-3456-7890']);

        $html = (string) $this->get('/kontak')->assertOk()->getContent();
        $main = $this->between($html, '<main', '</main>');

        $this->assertStringContainsString('href="https://wa.me/6281234567890"', $this->between($main, 'class="site-contact__label', '</dl>'));
        $this->assertSame(2, substr_count($main, 'class="site-addr site-paper"'));

        config(['site.contact.whatsapp' => '']);
        $this->assertStringNotContainsString('wa.me', (string) $this->get('/kontak')->assertOk()->getContent(), 'no number, no link that dials nobody');
    }

    public function test_the_sign_in_page_has_two_doors_and_the_customers_is_the_carton(): void
    {
        $html = (string) $this->get('/masuk')->assertOk()->getContent();

        $this->assertSame(1, preg_match('~<a href="'.preg_quote(url('/portal/login'), '~').'" class="site-door site-door--carton">~', $html));
        $this->assertSame(1, preg_match('~<a href="'.preg_quote(url('/admin/login'), '~').'" class="site-door site-paper">~', $html));
    }

    public function test_the_legal_text_stands_in_one_reading_column(): void
    {
        foreach (['/kebijakan-privasi', '/syarat-penjualan'] as $path) {
            $html = (string) $this->get($path)->assertOk()->getContent();

            $this->assertSame(1, substr_count($html, '<article class="site-article">'), $path);
            $this->assertStringContainsString('class="site-box site-box--board site-reading"', $html, $path);
        }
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

    /** The part of a page from one marker up to the next. */
    private function between(string $html, string $from, string $to): string
    {
        $this->assertStringContainsString($from, $html);
        $rest = substr($html, (int) strpos($html, $from));

        return substr($rest, 0, strpos($rest, $to) ?: null);
    }

    /** @param list<array<string, string>> $partners */
    private function partners(array $partners): void
    {
        app(SiteSettings::class)->set('partners', $partners);
    }
}
