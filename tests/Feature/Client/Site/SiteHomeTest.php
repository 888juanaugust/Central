<?php

namespace Tests\Feature\Client\Site;

use App\Client\Models\SiteImage;
use App\Client\Site\Copy;
use App\Models\Company\Branch;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The home: the first carton with the shipping label, then the row of hanging sheets, one for each group of parts; a live promo hangs above them. */
class SiteHomeTest extends TestCase
{
    private const PAGES = ['/', '/tentang-kami', '/mitra', '/rencana-pengembangan', '/kontak', '/masuk', '/kebijakan-privasi', '/syarat-penjualan'];

    public function test_the_eight_groups_each_hang_once_with_their_parts(): void
    {
        $html = $this->get('/')->assertOk()->getContent();
        $groups = Copy::records('groups');

        $this->assertCount(8, $groups);
        $this->assertSame(8, substr_count($html, 'data-sheet="group"'));
        foreach ($groups as $group) {
            $this->assertSame(1, preg_match_all('~<h3[^>]*>\s*'.preg_quote(e($group['name']), '~').'\s*</h3>~', $html), $group['name']);
        }
        $this->assertStringContainsString('Kampas rem', $html);
        $this->assertStringContainsString('Shock bagasi', $html);
        $this->assertStringContainsString('delapan kelompok', $html, 'the heading counts them in words');
    }

    public function test_the_heading_counts_the_groups_and_an_unknown_drawing_is_the_carton(): void
    {
        config(['site.groups' => [
            ['drawing' => 'bearing', 'name' => ['id' => 'Satu', 'en' => 'One'], 'short' => ['id' => 'Satu', 'en' => 'One'], 'parts' => ['id' => ['Oil seal'], 'en' => ['Oil seal']]],
            ['drawing' => 'nothing', 'name' => ['id' => 'Dua', 'en' => 'Two'], 'short' => ['id' => 'Dua', 'en' => 'Two'], 'parts' => ['id' => ['Baut'], 'en' => ['Bolt']]],
            ['drawing' => 'wiper', 'name' => ['id' => 'Tiga', 'en' => 'Three'], 'short' => ['id' => 'Tiga', 'en' => 'Three'], 'parts' => []],
        ]]);

        $html = $this->get('/')->assertOk()->getContent();
        preg_match_all('~<li class="site-slot" data-sheet="group".*?</article>~s', $html, $sheets);

        $this->assertCount(3, $sheets[0]);
        $this->assertStringContainsString('tiga kelompok', $html);
        $this->assertSame(1, substr_count($html, 'site-drawing--carton'), 'the one drawing nobody drew');
        $this->assertStringContainsString('site-drawing--carton', $sheets[0][1]);
        $this->assertStringContainsString('<ul', $sheets[0][0]);
        $this->assertStringNotContainsString('<ul', $sheets[0][2], 'a group with no parts draws no list');
        $this->assertSame(3, substr_count($html, 'name="needs"'), 'the label offers the same groups');
    }

    public function test_a_drawing_shown_twice_on_a_page_keeps_its_hatching_apart(): void
    {
        $group = ['drawing' => 'hydraulic', 'name' => ['id' => 'Rem', 'en' => 'Brakes'], 'short' => ['id' => 'Rem', 'en' => 'Brakes'], 'parts' => ['id' => ['Kaliper'], 'en' => ['Caliper']]];
        config(['site.groups' => [$group, $group]]);

        preg_match_all('/<pattern id="([^"]+)"/', $this->get('/')->assertOk()->getContent(), $patterns);

        $this->assertGreaterThan(1, count($patterns[1]));
        $this->assertSame($patterns[1], array_values(array_unique($patterns[1])), 'an id repeated takes the first drawing\'s colour');
    }

    public function test_a_live_promo_hangs_as_a_poster_and_the_groups_still_show(): void
    {
        $promo = $this->promo(['show_until' => today()->addDays(10)]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'data-sheet="promo"'));
        $this->assertStringContainsString('src="'.$promo->url().'"', $html);
        $this->assertStringContainsString('alt="Promo akhir tahun"', $html, 'the words inside an image are said in text too');
        $this->assertStringContainsString('Berlaku sampai', $html);
        $this->assertSame(8, substr_count($html, 'data-sheet="group"'));
    }

    public function test_a_promo_that_is_over_does_not_hang(): void
    {
        $this->promo(['show_until' => today()->subDay()]);

        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('data-sheet="promo"', $html);
        $this->assertSame(8, substr_count($html, 'data-sheet="group"'));
    }

    public function test_the_labels_from_row_names_the_trading_name_and_no_branch(): void
    {
        $from = fn (): string => trim(strip_tags('<'.$this->between((string) $this->get('/')->assertOk()->getContent(), 'class="site-label__from"', '</p>')));

        $this->assertSame(Copy::shortName(), html_entity_decode($from()), 'with no branch on file the row holds the trading name alone, not the head office city');

        Branch::query()->create(['name' => 'Jakarta (Pusat)', 'code' => 'JKT', 'used_all_user' => true, 'is_active' => true, 'is_default' => true]);
        Branch::query()->create(['name' => 'GUDANG B', 'code' => 'GDB', 'used_all_user' => false, 'is_active' => true]);

        $this->assertSame(Copy::shortName(), html_entity_decode($from()), 'the names of the branches, which are the office\'s own, stay off the label');
    }

    public function test_one_group_drops_the_count_and_no_group_draws_neither_the_row_nor_the_contents(): void
    {
        config(['site.contact.whatsapp' => '+62 812-3456-7890']);
        config(['site.groups' => [[
            'drawing' => 'bearing',
            'name' => ['id' => 'Bearing', 'en' => 'Bearings'],
            'short' => ['id' => 'Bearing', 'en' => 'Bearings'],
            'parts' => ['id' => ['Nap roda'], 'en' => ['Wheel hubs']],
        ]]]);

        $one = (string) $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('Isi kardusnya.</h2>', $one);
        $this->assertSame(1, substr_count($one, 'data-sheet="group"'));
        $this->assertStringContainsString('id="label-contents"', $one);

        config(['site.groups' => []]);

        $none = (string) $this->get('/')->assertOk()->getContent();

        $this->assertStringNotContainsString('id="groups-h"', $none);
        $this->assertStringNotContainsString('data-sheet="group"', $none);
        $this->assertStringNotContainsString('id="label-contents"', $none, 'a label with nothing to tick has no Contents row');
        $this->assertStringContainsString('data-label-send', $none, 'the label still sends its request');
    }

    public function test_the_labels_kinds_of_business_are_short_and_name_one_business(): void
    {
        config(['site.contact.whatsapp' => '+62 812-3456-7890']);
        $kinds = fn (string $html): string => $this->between($html, 'role="radiogroup"', '</div>');

        $indonesian = $kinds((string) $this->get('/')->assertOk()->getContent());
        foreach (['Toko', 'Distributor'] as $kind) {
            $this->assertStringContainsString('value="'.$kind.'">'.$kind.'</label>', $indonesian);
        }
        $this->assertSame(2, substr_count($indonesian, 'type="radio"'), 'parts shops and distributors, and no third kind');

        $english = $kinds((string) $this->withCookie('bahasa', 'en')->get('/')->assertOk()->getContent());
        foreach (['Parts shop', 'Distributor'] as $kind) {
            $this->assertStringContainsString('value="'.$kind.'">'.$kind.'</label>', $english, 'the message names one business, not a plural');
        }
        $this->assertSame(2, substr_count($english, 'type="radio"'));
    }

    public function test_the_home_is_addressed_to_parts_shops_and_distributors_each_on_a_slip_with_its_name_as_the_heading(): void
    {
        $html = (string) $this->get('/')->assertOk()->getContent();

        $flap = $this->between($this->between($html, 'class="site-flap"', '</div>'), '<p>', '</p>');
        $this->assertSame(['Toko sparepart', 'Distributor'], $this->texts($flap, 'span'), 'the flap of the first carton');

        $serves = $this->between($html, 'aria-labelledby="serves-h"', '</section>');
        $this->assertStringContainsString('Toko sparepart dan distributor di seluruh Indonesia.', $serves);
        $this->assertSame(2, substr_count($serves, 'class="site-addr site-paper"'));
        $this->assertSame(['Toko sparepart', 'Distributor'], $this->texts($serves, 'h3'), 'a slip is headed by the kind of buyer');
    }

    public function test_the_floating_sticker_starts_aside_on_the_home_where_the_label_has_its_action(): void
    {
        config(['site.contact.whatsapp' => '+62 812-3456-7890']);
        $sticker = fn (string $path): string => $this->between((string) $this->get($path)->assertOk()->getContent(), 'class="site-whatsapp"', '>');

        $this->assertStringContainsString('data-aside', $sticker('/'), 'on the home the sticker waits aside from the first paint: the label is in view');
        $this->assertStringNotContainsString('data-aside', $sticker('/kontak'), 'elsewhere it shows at once');
    }

    public function test_the_cookie_notice_comes_before_the_menu_so_the_keyboard_reaches_it_first(): void
    {
        $html = (string) $this->get('/')->assertOk()->getContent();

        $this->assertLessThan(strpos($html, 'data-site-notice'), strpos($html, 'class="site-skip"'), 'the skip link stays first');
        $this->assertLessThan(strpos($html, 'class="site-top"'), strpos($html, 'data-site-notice'));
    }

    public function test_the_folded_menu_draws_a_cross_to_close_it(): void
    {
        $summary = $this->between((string) $this->get('/')->assertOk()->getContent(), '<summary', '</summary>');

        $this->assertStringContainsString('data-ico-open', $summary);
        $this->assertStringContainsString('data-ico-close', $summary);
    }

    public function test_the_label_dials_the_whatsapp_number_and_names_every_group(): void
    {
        config(['site.contact.whatsapp' => '+62 812-3456-7890']);

        $label = $this->between((string) $this->get('/')->assertOk()->getContent(), 'id="label"', '</section>');

        $this->assertStringContainsString('data-wa="https://wa.me/6281234567890"', $label);
        $this->assertStringContainsString('href="https://wa.me/6281234567890"', $label, 'without the script the link still opens the chat');
        $this->assertSame(count(Copy::records('groups')), substr_count($label, 'name="needs"'));
        foreach (Copy::records('groups') as $group) {
            $this->assertStringContainsString('value="'.e($group['short']).'"', $label);
        }
        $this->assertSame(2, substr_count($label, 'name="kind"'), 'a parts shop or a distributor');
        $this->assertStringNotContainsString(' checked', $label, 'nothing is chosen for the visitor');
        $this->assertStringContainsString('name="business"', $label);
        $this->assertStringContainsString('name="city"', $label);
    }

    public function test_without_a_whatsapp_number_the_label_and_the_last_carton_point_to_the_contact_page(): void
    {
        config(['site.contact.whatsapp' => '']);

        $html = (string) $this->get('/')->assertOk()->getContent();
        $label = $this->between($html, 'id="label"', '</section>');
        $closing = $this->between($html, 'site-closing', '</section>');
        $contact = 'href="'.route('site.contact').'"';

        $this->assertStringNotContainsString('name="business"', $label);
        $this->assertStringContainsString($contact, $label);
        $this->assertStringContainsString($contact, $closing);
        $this->assertStringNotContainsString('wa.me', $html);
        $this->assertStringNotContainsString('class="site-whatsapp"', $html);
    }

    public function test_no_public_page_shows_an_amount(): void
    {
        $this->promo();

        foreach (self::PAGES as $path) {
            foreach (['id', 'en'] as $language) {
                $text = strip_tags((string) preg_replace('~<(script|style)\b.*?</\1>~s', '', (string) $this->withCookie('bahasa', $language)->get($path)->assertOk()->getContent()));

                $this->assertDoesNotMatchRegularExpression('/\bRp\.?\s?\d|\bIDR\b/', $text, "{$path} in {$language}");
            }
        }
    }

    public function test_the_brands_are_on_the_about_page_not_the_home(): void
    {
        $brand = Copy::list('brands')[0];

        $this->get('/')->assertOk()->assertDontSee($brand);
        $this->get(route('site.about'))->assertOk()->assertSee($brand);
    }

    public function test_the_roadmap_is_in_the_footer_not_the_header(): void
    {
        [$top, $bottom] = explode('<main', (string) $this->get('/')->assertOk()->getContent());
        $roadmap = 'href="'.route('site.roadmap').'"';

        $this->assertStringNotContainsString($roadmap, $top);
        $this->assertStringContainsString($roadmap, $bottom);
    }

    /** The part of a page from one marker up to the next. */
    /** @return list<string> What each element of that name says, in order. */
    private function texts(string $html, string $element): array
    {
        preg_match_all('~<'.$element.'\b[^>]*>(.*?)</'.$element.'>~s', $html, $found);

        return array_map(fn (string $inner): string => trim(html_entity_decode(strip_tags($inner))), $found[1]);
    }

    private function between(string $html, string $from, string $to): string
    {
        $this->assertStringContainsString($from, $html);
        $rest = substr($html, (int) strpos($html, $from));

        return substr($rest, 0, strpos($rest, $to) ?: null);
    }

    /** @param array<string, mixed> $attributes */
    private function promo(array $attributes = []): SiteImage
    {
        Storage::fake('public');

        return SiteImage::query()->create($attributes + [
            'kind' => SiteImage::PROMO,
            'title' => ['id' => 'Promo akhir tahun', 'en' => 'Year-end promo'],
            'text' => ['id' => 'Berlaku untuk pelanggan.', 'en' => 'For customers.'],
            'image_path' => 'promo/post.png',
            'link' => '/kontak',
            'is_active' => true,
            'sort' => 0,
        ]);
    }
}
