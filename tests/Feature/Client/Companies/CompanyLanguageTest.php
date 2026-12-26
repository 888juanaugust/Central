<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Companies;

use App\Client\Domain\Companies\Company;
use App\Client\Domain\Companies\CompanyContext;
use App\Client\Domain\Companies\CompanySchedule;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Modules\BaseModule;
use App\Modules\ModuleRegistry;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Work nobody is signed in for (a scheduled task, a queued job) writes in the
 * company's language: a bell notification or a stored sentence it makes is read
 * on that company's screens.
 */
final class CompanyLanguageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Artisan::command('probe:language', function () {
            $this->line('speaks: '.App::getLocale().', '.now()->translatedFormat('F'));
        });
        $this->travelTo('2027-05-12');
    }

    private function other(): Company
    {
        return Company::query()->where('slug', 'other')->firstOrFail();
    }

    private function speaks(Company $company, string $locale): void
    {
        app(CompanyContext::class)->run($company, fn () => app(Preferensi::class)->set(PreferensiKey::Language, $locale));
    }

    public function test_a_command_started_for_a_company_speaks_its_language(): void
    {
        $this->speaks($this->other(), 'id');
        App::setLocale('en');

        $this->artisan('probe:language', ['--in-company' => 'other'])->expectsOutput('speaks: id, Mei')->assertSuccessful();
    }

    public function test_a_command_called_while_a_company_is_open_keeps_the_callers_language(): void
    {
        app(Preferensi::class)->set(PreferensiKey::Language, 'id');
        App::setLocale('en'); // the signed-in user's own choice

        Artisan::call('probe:language');

        $this->assertStringContainsString('speaks: en, May', Artisan::output());
    }

    public function test_a_queued_job_speaks_its_companys_language_and_hands_the_workers_back(): void
    {
        config(['queue.default' => 'database']);
        $this->speaks($this->other(), 'id');
        App::setLocale('en');
        app(CompanyContext::class)->run($this->other(), function () {
            dispatch(function () {
                app(Preferensi::class)->set(PreferensiKey::CompanyName, 'Spoke '.App::getLocale().', '.now()->translatedFormat('F'));
            });
        });
        $this->assertSame(1, DB::table('shared.jobs')->count());

        $this->artisan('queue:work', ['--once' => true, '--stop-when-empty' => true])->assertSuccessful();

        app(CompanyContext::class)->run($this->other(), fn () => $this->assertSame('Spoke id, Mei', app(Preferensi::class)->get(PreferensiKey::CompanyName)));
        $this->assertSame('en', App::getLocale(), 'the worker speaks as before once the job has ended');
        $this->assertSame('May', now()->translatedFormat('F'));
    }

    public function test_a_scheduled_callback_speaks_its_companys_language(): void
    {
        app(Preferensi::class)->set(PreferensiKey::Language, 'en');
        $this->speaks($this->other(), 'id');
        App::setLocale('en');
        SpeakingModule::$spoke = [];
        $this->app->singleton(ModuleRegistry::class, fn () => new ModuleRegistry([SpeakingModule::class], app(Preferensi::class)));
        $schedule = new Schedule;

        app(CompanySchedule::class)->register($schedule);
        foreach ($schedule->events() as $event) {
            $event->run($this->app);
        }

        $this->assertSame(['test' => 'en, May', 'other' => 'id, Mei'], SpeakingModule::$spoke);
        $this->assertSame('en', App::getLocale(), 'the scheduler speaks as before once the task has ended');
    }

    public function test_a_job_run_inside_a_request_keeps_the_requests_language(): void
    {
        $this->speaks($this->other(), 'id');
        App::setLocale('en'); // the signed-in user's own choice; the queue is sync
        app(CompanyContext::class)->run($this->other(), function () {
            dispatch(function () {
                app(Preferensi::class)->set(PreferensiKey::CompanyName, 'Spoke '.App::getLocale());
            });
            $this->assertSame('Spoke en', app(Preferensi::class)->get(PreferensiKey::CompanyName));
        });
    }
}

/** A module whose scheduled callback notes the language it runs in, per company. */
final class SpeakingModule extends BaseModule
{
    /** @var array<string, string> */
    public static array $spoke = [];

    public static function key(): string
    {
        return 'speaking';
    }

    public static function menuKeys(): array
    {
        return [];
    }

    public static function schedule(Schedule $schedule): void
    {
        $schedule->call(function (): void {
            self::$spoke[app(CompanyContext::class)->current()->slug] = App::getLocale().', '.now()->translatedFormat('F');
        })->name('speak');
    }
}
