<?php

namespace Tests\Feature\Client\Site;

use Tests\TestCase;

/** The language switch: Indonesian by default, English one link away and then remembered, never a redirect off this host. */
class SiteLanguageTest extends TestCase
{
    public function test_the_site_speaks_indonesian_by_default_and_the_copy_follows(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('<html lang="id"', false)
            ->assertSee('Distributor grosir suku cadang otomotif')
            ->assertSee('Grosir suku cadang otomotif, dikirim dari cabang terdekat.')
            ->assertSee('Tentang kami')->assertSee('Kelompok suku cadang')->assertSee('Rem &amp; hidraulik', false)
            ->assertDontSee('Wholesale distributor')->assertDontSee('Groups of spare parts')->assertDontSee('Brakes &amp; hydraulics', false);
    }

    public function test_english_is_one_link_away_and_then_remembered(): void
    {
        $switched = $this->from('/tentang-kami')->get('/bahasa/en')
            ->assertRedirect(url('/tentang-kami'))
            ->assertCookie('bahasa', 'en');
        // One year, as the privacy policy says: never longer than the policy promises.
        $this->assertEqualsWithDelta(now()->addYear()->getTimestamp(), $switched->getCookie('bahasa')->getExpiresTime(), 86400 * 2);

        $this->withCookie('bahasa', 'en')->get('/')->assertOk()
            ->assertSee('<html lang="en"', false)
            ->assertSee('Wholesale distributor of automotive spare parts')
            ->assertSee('Wholesale automotive spare parts, shipped from the nearest branch.')
            ->assertSee('About us')->assertSee('Groups of spare parts')->assertSee('Brakes &amp; hydraulics', false)
            ->assertDontSee('Distributor grosir')->assertDontSee('Kelompok suku cadang')->assertDontSee('Rem &amp; hidraulik', false);

        $this->withCookie('bahasa', 'en')->get('/kontak')->assertOk()->assertSee('Business hours')->assertSee('Monday to Friday');
    }

    public function test_the_switch_offers_only_the_other_language(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('href="'.url('/bahasa/en').'"', false)
            ->assertDontSee('href="'.url('/bahasa/id').'"', false);
        $this->withCookie('bahasa', 'en')->get('/')->assertOk()
            ->assertSee('href="'.url('/bahasa/id').'"', false)
            ->assertDontSee('href="'.url('/bahasa/en').'"', false);
    }

    public function test_an_unknown_language_is_refused_and_a_bad_cookie_is_ignored(): void
    {
        $this->get('/bahasa/fr')->assertNotFound();
        $this->withCookie('bahasa', 'fr')->get('/')->assertOk()->assertSee('<html lang="id"', false);
    }

    public function test_the_switch_never_redirects_off_this_host(): void
    {
        $this->from('https://evil.example/phish')->get('/bahasa/en')->assertRedirect(url('/'));
        $this->from(url('/').'.evil.example/')->get('/bahasa/en')->assertRedirect(url('/'));
        $this->from('/mitra')->get('/bahasa/id')->assertRedirect(url('/mitra'))->assertCookie('bahasa', 'id');
    }
}
