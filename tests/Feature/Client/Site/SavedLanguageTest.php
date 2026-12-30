<?php

namespace Tests\Feature\Client\Site;

use App\Client\Filament\Pages\Website;
use App\Client\Models\SiteSetting;
use App\Client\Site\Copy;
use App\Client\Site\SiteSettings;
use App\Domain\Shared\Locales;
use App\Models\Company\AuditLog;
use Livewire\Livewire;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/**
 * A bilingual text is saved a language at a time. The language the Owner did not change is not saved, so it goes
 * on following the site's own copy when that copy changes; only what was typed is kept.
 */
class SavedLanguageTest extends TestCase
{
    use OrderFlow;

    private const MIGRATION = 'app/Client/database/migrations/2026_12_30_000200_saved_site_texts_keep_only_what_was_typed.php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
    }

    public function test_a_summary_changed_in_indonesian_leaves_english_following_the_sites_own_copy(): void
    {
        Livewire::test(Website::class)->assertOk()
            ->fillForm(['summary.id' => 'Grosir suku cadang untuk toko di seluruh Indonesia.'])
            ->call('save')->assertHasNoFormErrors()->assertNotified();

        $this->assertSame(['id' => 'Grosir suku cadang untuk toko di seluruh Indonesia.'], SiteSetting::query()->findOrFail('summary')->value, 'only the language that was typed is saved');
        $this->assertSame(config('site.summary.en'), Copy::value('summary')['en']);

        config(['site.summary.en' => 'The site says something new about itself.']);
        app(SiteSettings::class)->forget();

        $this->withCookie('bahasa', 'en')->get('/')->assertOk()->assertSee('The site says something new about itself.');
        $this->withCookie('bahasa', 'id')->get('/')->assertOk()->assertSee('Grosir suku cadang untuk toko di seluruh Indonesia.');
        Livewire::test(Website::class)->assertFormSet([
            'summary.id' => 'Grosir suku cadang untuk toko di seluruh Indonesia.',
            'summary.en' => 'The site says something new about itself.',
        ]);
    }

    public function test_a_profile_changed_in_english_leaves_the_indonesian_paragraphs_following_the_sites_own(): void
    {
        Livewire::test(Website::class)
            ->fillForm(['profile.en' => "First paragraph.\n\nSecond paragraph."])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame(['en' => ['First paragraph.', 'Second paragraph.']], SiteSetting::query()->findOrFail('profile')->value);

        config(['site.profile.id' => ['Paragraf baru dari situs.']]);
        app(SiteSettings::class)->forget();

        Locales::apply('id');
        $this->assertSame(['Paragraf baru dari situs.'], Copy::list('profile'));
        Locales::apply('en');
        $this->assertSame(['First paragraph.', 'Second paragraph.'], Copy::list('profile'));
    }

    public function test_a_language_emptied_goes_back_to_the_sites_own_text(): void
    {
        $settings = app(SiteSettings::class);
        $settings->set('tagline', ['id' => 'Grosir suku cadang', 'en' => 'Parts wholesale']);

        $settings->set('tagline', ['id' => 'Grosir suku cadang', 'en' => '']);

        $this->assertSame(['id' => 'Grosir suku cadang'], SiteSetting::query()->findOrFail('tagline')->value);
        $this->assertSame(config('site.tagline.en'), Copy::value('tagline')['en']);

        $settings->set('tagline', ['id' => null, 'en' => null]);
        $this->assertNull(SiteSetting::query()->find('tagline'), 'nothing typed, nothing saved');
        $this->assertSame(config('site.tagline'), Copy::value('tagline'));
    }

    public function test_a_pair_saved_whole_before_reads_as_it_did_and_sheds_the_untouched_language_on_the_next_save(): void
    {
        // As the screen saved it before: the Owner's Indonesian, and English as the site had it that day.
        SiteSetting::query()->create(['key' => 'summary', 'value' => ['id' => 'Grosir untuk toko.', 'en' => config('site.summary.en')], 'updated_at' => now()]);
        app(SiteSettings::class)->forget();
        $this->assertSame(['id' => 'Grosir untuk toko.', 'en' => config('site.summary.en')], Copy::value('summary'));
        $logs = AuditLog::query()->where('action', 'site_setting_changed')->count();

        Livewire::test(Website::class)->call('save')->assertHasNoFormErrors();

        $this->assertSame(['id' => 'Grosir untuk toko.'], SiteSetting::query()->findOrFail('summary')->value);
        $this->assertSame($logs, AuditLog::query()->where('action', 'site_setting_changed')->count(), 'the site says the same, so nothing is logged');
    }

    public function test_saving_the_screen_again_without_a_change_logs_nothing(): void
    {
        Livewire::test(Website::class)
            ->fillForm([
                'summary.id' => 'Grosir untuk toko.',
                'faq' => [['question' => ['id' => 'Apakah ada minimum order?', 'en' => 'Is there a minimum order?'], 'answer' => ['id' => 'Tidak ada.', 'en' => 'There is none.']]],
            ])
            ->call('save')->assertHasNoFormErrors();
        $logs = AuditLog::query()->where('action', 'site_setting_changed')->count();
        $this->assertGreaterThan(0, $logs);

        Livewire::test(Website::class)->call('save')->assertHasNoFormErrors();

        $this->assertSame($logs, AuditLog::query()->where('action', 'site_setting_changed')->count(), 'the column keeps a record\'s fields in its own order; that is no change');
    }

    public function test_a_version_that_only_looks_like_the_same_number_is_a_change(): void
    {
        $settings = app(SiteSettings::class);
        $settings->set('legal.terms.version', '1.10');
        $settings->set('legal.terms.version', '1.1');

        $this->assertSame('1.1', Copy::value('legal.terms.version'));
    }

    public function test_the_texts_saved_whole_before_are_tidied_once_without_a_log_entry(): void
    {
        $typed = now()->subDays(3)->startOfSecond();
        SiteSetting::query()->create(['key' => 'summary', 'value' => ['id' => 'Grosir untuk toko.', 'en' => config('site.summary.en')], 'updated_by' => auth()->id(), 'updated_at' => $typed]);
        SiteSetting::query()->create(['key' => 'tagline', 'value' => ['id' => 'Grosir suku cadang', 'en' => 'Parts wholesale'], 'updated_at' => now()]);
        SiteSetting::query()->create(['key' => 'contact.phone', 'value' => '+62 21 777 0000', 'updated_at' => now()]);
        $logs = AuditLog::query()->count();

        (require base_path(self::MIGRATION))->up();
        (require base_path(self::MIGRATION))->up();
        app(SiteSettings::class)->forget();

        $summary = SiteSetting::query()->findOrFail('summary');
        $this->assertSame(['id' => 'Grosir untuk toko.'], $summary->value);
        $this->assertTrue($typed->equalTo($summary->updated_at) && $summary->updated_by === auth()->id(), 'who typed it, and when, stays');
        $this->assertEquals(['id' => 'Grosir suku cadang', 'en' => 'Parts wholesale'], SiteSetting::query()->findOrFail('tagline')->value, 'both languages typed, both kept');
        $this->assertSame('+62 21 777 0000', SiteSetting::query()->findOrFail('contact.phone')->value);
        $this->assertSame($logs, AuditLog::query()->count(), 'what the site says did not change');
    }
}
