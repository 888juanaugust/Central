<?php

namespace Tests\Feature\Client\Site;

use App\Client\Models\SiteSetting;
use App\Client\Site\Copy;
use App\Client\Site\SiteSettings;
use App\Models\Company\AuditLog;
use Tests\TestCase;

/**
 * Texts saved on the Website screen before the site stopped naming workshops. A pair is saved whole, so a
 * summary changed in one language kept the other as it stood then, and so did a profile. The saved copy follows
 * the site: the old phrases go, what the Owner wrote stays.
 */
class SavedCopyBuyersTest extends TestCase
{
    private const MIGRATION = 'app/Client/database/migrations/2026_12_30_000100_saved_site_copy_names_parts_shops_and_distributors.php';

    private const OLD_SUMMARY_EN = 'We supply automotive spare parts wholesale to workshops, parts shops and distributors across Indonesia. Stock ships from the nearest branch, prices are set per customer, and invoicing is kept in order.';

    public function test_a_saved_summary_loses_the_workshops_and_keeps_the_side_the_owner_wrote(): void
    {
        $own = 'Grosir suku cadang otomotif untuk toko di seluruh Indonesia.';
        $this->save('summary', ['id' => $own, 'en' => self::OLD_SUMMARY_EN]);
        $this->assertStringContainsString('workshops', (string) $this->withCookie('bahasa', 'en')->get('/')->getContent(), 'the English footer names workshops before');

        $this->migrate();

        $this->assertSame(['id' => $own], SiteSetting::query()->findOrFail('summary')->value, 'the side the Owner wrote stays, and only that side is saved');
        $this->assertSame(config('site.summary.en'), Copy::value('summary')['en']);
        $this->assertStringNotContainsStringIgnoringCase('workshop', (string) $this->withCookie('bahasa', 'en')->get('/')->getContent());
        $this->assertStringContainsString($own, (string) $this->withCookie('bahasa', 'id')->get('/')->getContent());
    }

    public function test_a_saved_profile_that_was_the_sites_old_text_gives_way_to_the_sites_own(): void
    {
        $this->save('profile', $this->oldProfile());

        $this->migrate();

        $this->assertNull(SiteSetting::query()->find('profile'), 'a text that reads as the site\'s own is no longer saved');
        foreach (['id' => 'bengkel', 'en' => 'workshop'] as $language => $word) {
            $about = (string) $this->withCookie('bahasa', $language)->get('/tentang-kami')->assertOk()->getContent();
            $this->assertStringNotContainsStringIgnoringCase($word, $about, "the about page in {$language}");
            $this->assertStringContainsString(e(config("site.profile.{$language}.0")), $about);
        }
    }

    public function test_a_profile_the_owner_reworded_keeps_its_words_and_loses_only_the_old_phrases(): void
    {
        $profile = $this->oldProfile();
        $profile['id'][2] = 'Kami berdiri sejak lama dan terus tumbuh bersama pelanggan.';
        $this->save('profile', $profile);

        $this->migrate();

        $this->assertSame(['id'], array_keys(SiteSetting::query()->findOrFail('profile')->value), 'English reads as the site\'s own again, so it is no longer saved');
        $saved = Copy::value('profile');
        $this->assertSame('Kami berdiri sejak lama dan terus tumbuh bersama pelanggan.', $saved['id'][2]);
        $this->assertSame(config('site.profile.id.0'), $saved['id'][0]);
        $this->assertSame(config('site.profile.id.1'), $saved['id'][1]);
        $this->assertSame(config('site.profile.en'), $saved['en']);
    }

    public function test_the_change_is_in_the_activity_log_with_the_text_before_and_after(): void
    {
        $this->save('summary', ['id' => 'Grosir suku cadang untuk toko.', 'en' => self::OLD_SUMMARY_EN]);
        $before = AuditLog::query()->where('action', 'site_setting_changed')->count();

        $this->migrate();

        $log = AuditLog::query()->where('action', 'site_setting_changed')->latest('id')->firstOrFail();
        $this->assertSame($before + 1, AuditLog::query()->where('action', 'site_setting_changed')->count());
        $this->assertSame('summary', $log->reference);
        $this->assertSame(self::OLD_SUMMARY_EN, $log->meta['before']['en']);
        $this->assertSame(config('site.summary.en'), $log->meta['after']['en']);
    }

    public function test_a_saved_text_that_names_no_workshop_is_left_alone_and_a_second_run_changes_nothing(): void
    {
        $own = ['id' => 'Grosir suku cadang untuk toko.', 'en' => 'Wholesale spare parts for shops.'];
        $this->save('summary', $own);
        $this->save('tagline', ['id' => 'Mitra bengkel dan toko', 'en' => 'A partner to workshops and shops']);
        $logs = AuditLog::query()->count();

        $this->migrate();
        $this->migrate();

        $this->assertEquals($own, SiteSetting::query()->findOrFail('summary')->value);
        $this->assertSame('Mitra bengkel dan toko', SiteSetting::query()->findOrFail('tagline')->value['id'], 'a sentence of the Owner\'s own is the Owner\'s to change');
        $this->assertSame($logs, AuditLog::query()->count());
    }

    /** @return array{id: list<string>, en: list<string>} The profile as the site had it while it named workshops. */
    private function oldProfile(): array
    {
        return [
            'id' => [
                'Kami adalah distributor grosir suku cadang otomotif. Kami melayani bengkel, toko sparepart, dan distributor, bukan pembeli eceran.',
                'Lewat jaringan pemasok yang dibangun bertahun-tahun, kami menyediakan stok kategori yang paling sering dibutuhkan bengkel: hydraulic part, suspension part, electric part, dan bearing part.',
                config('site.profile.id.2'),
            ],
            'en' => [
                'We are a wholesale distributor of automotive spare parts. We serve workshops, parts shops and distributors, not retail buyers.',
                'Through a supplier network built over many years, we keep stock of the categories workshops need most often: hydraulic parts, suspension parts, electric parts and bearings.',
                config('site.profile.en.2'),
            ],
        ];
    }

    private function save(string $key, mixed $value): void
    {
        app(SiteSettings::class)->set($key, $value);
    }

    private function migrate(): void
    {
        (require base_path(self::MIGRATION))->up();
        app(SiteSettings::class)->forget();
    }
}
