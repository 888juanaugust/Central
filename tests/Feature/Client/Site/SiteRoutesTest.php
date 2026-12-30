<?php

namespace Tests\Feature\Client\Site;

use App\Client\Models\SiteSetting;
use App\Client\Site\Http\SiteContentSecurityPolicy;
use App\Client\Site\Sitemap;
use App\Client\Site\SiteSettings;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Models\Company\Branch;
use App\Models\Company\PaymentTerm;
use App\Providers\Filament\AdminPanelProvider;
use Illuminate\Http\Request;
use Illuminate\Routing\CompiledRouteCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The public site: every page open, no price anywhere, the legal pages Indonesian, the strict policy, robots and the sitemap. */
class SiteRoutesTest extends TestCase
{
    /** @return array<string, array{0: string}> */
    public static function pages(): array
    {
        return [
            'home' => ['/'], 'about' => ['/tentang-kami'], 'partners' => ['/mitra'], 'roadmap' => ['/rencana-pengembangan'],
            'contact' => ['/kontak'], 'privacy' => ['/kebijakan-privasi'], 'terms' => ['/syarat-penjualan'], 'sign in' => ['/masuk'],
        ];
    }

    #[DataProvider('pages')]
    public function test_every_page_renders_without_a_login_in_indonesian_with_its_canonical_and_schema(string $path): void
    {
        $response = $this->get($path)->assertOk()
            ->assertSee('<html lang="id"', false)
            ->assertSee('rel="canonical" href="'.url($path === '/' ? '' : $path).'"', false)
            ->assertSee('"@context":"https://schema.org"', false)
            ->assertSee('Javaindo');
        $html = $response->getContent();

        $this->assertDoesNotMatchRegularExpression('/\bRp\b|\bIDR\b/', $html, "{$path} shows a price");
        $this->assertStringNotContainsString('<script nonce', $html, 'no inline script: the site runs under a strict policy');
        $this->assertStringNotContainsString(' style="', $html, 'no inline style');
        $this->assertStringNotContainsStringIgnoringCase('livewire', $html, 'nothing the site does not use is loaded');
    }

    public function test_the_root_is_the_site_and_no_longer_a_redirect_to_the_panel(): void
    {
        $this->get('/')->assertOk()->assertSee('<main', false);
    }

    public function test_the_root_is_the_landing_page_with_the_route_cache_too(): void
    {
        $routes = app('router')->getRoutes();
        $root = array_values(array_filter($routes->getRoutes(), fn ($route) => $route->uri() === '/'));
        $this->assertCount(1, $root, 'one route for "/": the base\'s redirect to the panel is gone');
        $this->assertSame('site.home', $root[0]->getName());

        // What `php artisan optimize` caches in production: the compiled matcher takes the first
        // route registered for a URI, so a leftover redirect would win there and not here.
        $compiled = $routes->compile();
        $cached = (new CompiledRouteCollection($compiled['compiled'], $compiled['attributes']))
            ->setRouter(app('router'))->setContainer(app());
        $this->assertSame('site.home', $cached->match(Request::create('/', 'GET'))->getName());
    }

    public function test_the_site_carries_a_second_stricter_content_policy_the_panels_do_not(): void
    {
        $policies = $this->get('/')->assertOk()->headers->all('content-security-policy');
        $this->assertCount(2, $policies, 'the base policy and the site policy, both enforced');
        $this->assertContains(SiteContentSecurityPolicy::POLICY, $policies);
        $this->assertStringNotContainsString("'unsafe-inline'", SiteContentSecurityPolicy::POLICY);

        $this->assertCount(1, $this->get('/admin/login')->headers->all('content-security-policy'));
    }

    public function test_the_legal_pages_stay_indonesian_whatever_the_cookie_says(): void
    {
        app(Preferensi::class)->set(PreferensiKey::CreditNoticeDays, 120);
        app(Preferensi::class)->set(PreferensiKey::CreditFreezeDays, 150);

        $privacy = $this->withCookie('bahasa', 'en')->get('/kebijakan-privasi')->assertOk()
            ->assertSee('<html lang="id"', false)->assertSee('Kebijakan Privasi')->assertSee('UU PDP')->assertSee('bahasa')
            ->assertDontSee('Privacy policy')->assertDontSee('Sign in');
        $this->assertStringContainsString('Kebijakan privasi', $privacy->getContent(), 'the chrome is Indonesian too');

        $this->withCookie('bahasa', 'en')->get('/syarat-penjualan')->assertOk()
            ->assertSee('<html lang="id"', false)->assertSee('Syarat Penjualan')
            ->assertSee('120 hari')->assertSee('150 hari', false)->assertSee('2% per bulan')
            ->assertDontSee('Terms of sale');
    }

    public function test_the_privacy_policy_names_its_processors_and_the_deadlines_by_their_articles(): void
    {
        $this->get('/kebijakan-privasi')->assertOk()
            ->assertSee('Peraturan Pemerintah Nomor 33 Tahun 2026')
            ->assertSee('Penyedia server dan pencadangan')->assertSee('Penyedia layanan email')
            ->assertSee('sesuai Pasal 30 UU PDP')->assertSee('sesuai Pasal 32 UU PDP')->assertSee('sesuai Pasal 41 UU PDP')
            ->assertDontSee('Pasal 37')
            ->assertSee('identitasnya tidak dapat kami pastikan')
            ->assertSee('melalui WhatsApp'); // the one way data may leave the country, while the button is on

        config(['site.contact.whatsapp' => '']);
        $this->get('/kebijakan-privasi')->assertOk()->assertDontSee('melalui WhatsApp');
    }

    public function test_the_terms_of_sale_carry_a_complaint_service_with_its_time_limits_and_the_ministry_contact(): void
    {
        app(SiteSettings::class)->set('legal.terms.complaint_reply_days', 1);

        $this->get('/syarat-penjualan')->assertOk()
            ->assertSee('14. Pengaduan')
            ->assertSee('paling lambat 1 hari kerja')->assertSee('paling lambat 14 hari kerja')
            ->assertSee('Direktorat Jenderal Perlindungan Konsumen dan Tertib Niaga')
            ->assertSee('pengaduan.konsumen@kemendag.go.id')
            ->assertSee('16. Hubungi kami');
    }

    /**
     * The company sells to parts shops and distributors. No page names another kind of buyer, the privacy policy
     * and the terms of sale included.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function pagesInBothLanguages(): array
    {
        $pages = [];
        foreach (self::pages() as $name => [$path]) {
            $pages["{$name}, Indonesian"] = [$path, 'id'];
            $pages["{$name}, English"] = [$path, 'en'];
        }

        return $pages;
    }

    #[DataProvider('pagesInBothLanguages')]
    public function test_no_page_names_workshops_among_the_buyers(string $path, string $language): void
    {
        $html = (string) $this->withCookie('bahasa', $language)->get($path)->assertOk()->getContent();

        $this->assertStringNotContainsStringIgnoringCase('bengkel', $html, "{$path} ({$language})");
        $this->assertStringNotContainsStringIgnoringCase('workshop', $html, "{$path} ({$language})");
    }

    public function test_the_legal_pages_say_who_the_buyers_are_and_carry_the_version_that_says_so(): void
    {
        $privacy = (string) $this->get('/kebijakan-privasi')->assertOk()->getContent();
        $this->assertStringContainsString('Layanan kami ditujukan untuk pelaku usaha: toko sparepart dan distributor, bukan pembeli eceran.', $privacy);
        $this->assertStringContainsString('Berlaku sejak 30 Desember 2026 · Versi 1.3', $privacy);

        $terms = (string) $this->get('/syarat-penjualan')->assertOk()->getContent();
        $this->assertStringContainsString('Pembeli kami adalah toko sparepart dan distributor yang membeli untuk dijual kembali', $terms);
        $this->assertStringContainsString('Berlaku sejak 30 Desember 2026 · Versi 1.2', $terms);
    }

    public function test_the_contact_page_shows_where_the_active_branches_are_and_no_page_names_one(): void
    {
        Branch::query()->create(['name' => 'GUDANG B', 'code' => 'GDB', 'used_all_user' => true, 'is_active' => true, 'is_default' => true, 'address' => 'Jl. Contoh No. 1, Jakarta', 'phone_number' => '+62 21 555 0100', 'latitude' => -6.2, 'longitude' => 106.816]);
        Branch::query()->create(['name' => 'Pos Kilat 7', 'code' => 'PK7', 'used_all_user' => false, 'is_active' => true, 'address' => 'Jl. Pahlawan 2, Surabaya']);
        Branch::query()->create(['name' => 'Rak Titipan', 'code' => 'RTP', 'used_all_user' => false, 'is_active' => true]);
        Branch::query()->create(['name' => 'Closed', 'code' => 'OLD', 'used_all_user' => false, 'is_active' => false, 'address' => 'Jl. Lama 9, Medan']);

        $contact = (string) $this->get('/kontak')->assertOk()
            ->assertSee('Jl. Contoh No. 1, Jakarta')->assertSee('+62 21 555 0100')
            ->assertSee('https://www.google.com/maps?q=-6.2', false)
            ->assertSee('<span class="site-sr">: Jl. Contoh No. 1, Jakarta</span>', false)
            ->assertSee('Jl. Pahlawan 2, Surabaya')
            ->assertDontSee('Jl. Lama 9, Medan')
            ->getContent();
        $this->assertSame(2, substr_count($contact, 'class="site-addr site-paper"'), 'a branch with a name and nothing else has no slip');

        // A branch's name is the office's own (a warehouse's working name, say): no page prints it, the footer and the search engines' data included.
        foreach (['/', '/kontak', '/tentang-kami'] as $path) {
            $html = (string) $this->get($path)->assertOk()->getContent();
            foreach (['GUDANG B', 'Pos Kilat 7', 'Rak Titipan', 'Closed'] as $name) {
                $this->assertStringNotContainsString($name, $html, "{$name} on {$path}");
            }
        }

        $this->assertSame(1, preg_match('~<script type="application/ld\+json">(.*?)</script>~s', (string) $this->get('/')->getContent(), $found));
        $this->assertSame([
            ['@type' => 'Place', 'address' => ['@type' => 'PostalAddress', 'streetAddress' => 'Jl. Contoh No. 1, Jakarta', 'addressCountry' => 'ID'], 'telephone' => '+62 21 555 0100'],
            ['@type' => 'Place', 'address' => ['@type' => 'PostalAddress', 'streetAddress' => 'Jl. Pahlawan 2, Surabaya', 'addressCountry' => 'ID']],
        ], json_decode($found[1], true)['location'], 'the data for search engines says where, not what the office calls it');
    }

    public function test_the_contact_page_has_no_branches_carton_when_no_branch_has_an_address_a_phone_or_a_map(): void
    {
        Branch::query()->create(['name' => 'Rak Titipan', 'code' => 'RTP', 'used_all_user' => true, 'is_active' => true, 'is_default' => true]);

        $this->get('/kontak')->assertOk()->assertDontSee('id="cabang"', false)->assertDontSee('Rak Titipan');
    }

    public function test_the_home_shows_what_a_buyer_gets_in_the_portal_without_an_amount(): void
    {
        $html = (string) $this->withCookie('bahasa', 'en')->get('/')->assertOk()
            ->assertSee('Next month, order the same carton without a phone call.')
            ->assertSeeInOrder(['Repeat your last order', 'Your free credit', 'your own prices', 'Order history', 'Open invoices'])
            ->getContent();
        $slip = substr($html, (int) strpos($html, 'class="site-slip site-paper"'));
        $slip = substr($slip, 0, (int) strpos($slip, '</figure>'));

        $this->assertStringContainsString('64%', $slip);
        $this->assertStringContainsString('aria-hidden="true"', $slip, 'the picture is named once and its insides are not read out');
        $this->assertDoesNotMatchRegularExpression('/Rp|IDR|\d{4,}/', strip_tags($slip), 'parts and quantities only, never an amount');
        $this->withCookie('bahasa', 'id')->get('/')->assertOk()->assertSee('Ulangi pesanan terakhir');
    }

    public function test_the_faq_takes_its_numbers_from_the_payment_term_and_the_terms_of_sale(): void
    {
        PaymentTerm::query()->create(['name' => 'Net 45', 'due_days' => 45, 'is_default' => true]);
        app(SiteSettings::class)->set('legal.terms.claim_days', 5);

        $html = $this->withCookie('bahasa', 'en')->get('/')->assertOk()
            ->assertSee('Frequently asked questions')
            ->assertSee('<details', false)
            ->assertSee('45 days')->assertSee('5 working days')
            ->assertSee('"@type":"FAQPage"', false)
            ->getContent();
        $this->assertStringNotContainsString(':credit_days', $html);
        $this->assertStringNotContainsString(':claim_days', $html);

        $this->withCookie('bahasa', 'id')->get('/')->assertOk()->assertSee('45 hari')->assertSee('5 hari kerja');
    }

    public function test_the_whatsapp_button_dials_the_digits_and_hides_without_a_number(): void
    {
        app(SiteSettings::class)->set('contact.whatsapp', '+62 812-3456-7890');
        $this->get('/tentang-kami')->assertOk()
            ->assertSee('href="https://wa.me/6281234567890"', false)
            ->assertSee('class="site-whatsapp"', false);

        app(SiteSettings::class)->forget();
        SiteSetting::query()->delete();
        config(['site.contact.whatsapp' => '']);
        $this->get('/tentang-kami')->assertOk()->assertDontSee('class="site-whatsapp"', false)->assertDontSee('wa.me', false);
    }

    public function test_the_cookie_notice_waits_hidden_for_the_script_and_the_privacy_policy_names_its_storage(): void
    {
        $this->withCookie('bahasa', 'en')->get('/')->assertOk()
            ->assertSee('data-site-notice hidden', false)
            ->assertSee('Only technical cookies')
            ->assertSee('href="'.route('site.privacy').'"', false);
        $this->get('/kebijakan-privasi')->assertOk()->assertSee('penyimpanan lokal');
    }

    public function test_customers_see_the_trading_name_and_staff_see_central(): void
    {
        app(Preferensi::class)->set(PreferensiKey::CompanyName, 'CV Javaindo');

        $home = $this->get('/')->assertOk()
            ->assertSee('<title>Javaindo · ', false)
            ->assertSee('<meta property="og:site_name" content="Javaindo">', false)
            ->assertSee('"legalName":"CV Javaindo"', false)
            ->getContent();
        $this->assertStringNotContainsString('Central', $home, 'the staff system never shows on the public site');
        $this->get('/tentang-kami')->assertOk()->assertSee('CV Javaindo'); // the legal name, on the about page

        $this->get('/portal/login')->assertOk()->assertSee('Javaindo · Portal')->assertDontSee('Central');
        $this->get('/admin/login')->assertOk()->assertSee('Central')->assertDontSee('Javaindo');
        $this->assertSame('Central', AdminPanelProvider::brandName(), 'the staff name wins over the company name');

        app(SiteSettings::class)->set('short_name', 'Java Indo');
        $this->get('/')->assertOk()->assertSee('<title>Java Indo · ', false);
        $this->get('/portal/login')->assertOk()->assertSee('Java Indo · Portal');
    }

    public function test_the_sign_in_page_offers_the_portal_and_the_panel(): void
    {
        $this->get('/masuk')->assertOk()
            ->assertSee('href="'.url('/portal/login').'"', false)
            ->assertSee('href="'.url('/admin/login').'"', false);
    }

    public function test_robots_blocks_the_panels_and_the_sitemap_lists_the_public_pages_only(): void
    {
        $this->get('/robots.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
            ->assertSee('Disallow: /admin')->assertSee('Disallow: /portal')->assertSee('Sitemap: '.url('/sitemap.xml'));

        $sitemap = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        foreach (Sitemap::ROUTES as $name) {
            $sitemap->assertSee('<loc>'.route($name).'</loc>', false);
        }
        $this->assertSame(count(Sitemap::ROUTES), substr_count($sitemap->getContent(), '<loc>'));
        $sitemap->assertDontSee('/admin')->assertDontSee('/portal');
    }
}
