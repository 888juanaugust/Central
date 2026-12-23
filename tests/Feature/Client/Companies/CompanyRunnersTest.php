<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Companies;

use App\Client\Domain\Companies\Company;
use App\Client\Domain\Companies\CompanyContext;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CompanyRunnersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Artisan::command('probe:company', function () {
            $this->line('open: '.(app(CompanyContext::class)->current()?->slug ?? 'none'));
        });
    }

    private function other(): Company
    {
        return Company::query()->where('slug', 'other')->firstOrFail();
    }

    public function test_a_job_runs_in_the_company_that_queued_it(): void
    {
        config(['queue.default' => 'database']);
        app(CompanyContext::class)->run($this->other(), function () {
            dispatch(function () {
                app(Preferensi::class)->set(PreferensiKey::CompanyName, 'Queued in other');
            });
        });
        $this->assertSame(1, DB::table('shared.jobs')->count());

        $this->artisan('queue:work', ['--once' => true, '--stop-when-empty' => true])->assertSuccessful();

        $this->assertSame('test', app(CompanyContext::class)->current()?->slug);
        $this->assertNotSame('Queued in other', app(Preferensi::class)->get(PreferensiKey::CompanyName));
        app(CompanyContext::class)->run($this->other(), fn () => $this->assertSame('Queued in other', app(Preferensi::class)->get(PreferensiKey::CompanyName)));
    }

    public function test_command_takes_a_company(): void
    {
        $this->artisan('probe:company', ['--in-company' => 'other'])->expectsOutput('open: other')->assertSuccessful();
    }

    public function test_nested_command_keeps_the_open_company(): void
    {
        Artisan::call('probe:company');

        $this->assertStringContainsString('open: test', Artisan::output());
    }

    public function test_an_unknown_company_is_refused(): void
    {
        $this->expectExceptionMessage('No company has the slug nowhere.');

        Artisan::call('probe:company', ['--in-company' => 'nowhere']);
    }

    public function test_each_company_runs_a_command_everywhere(): void
    {
        $this->artisan('central:each-company', ['line' => 'probe:company'])
            ->expectsOutput('open: test')
            ->expectsOutput('open: other')
            ->assertSuccessful();
    }

    public function test_schedule_has_each_task_once_per_company(): void
    {
        $commands = collect(app(Schedule::class)->events())->map(fn ($event) => (string) $event->command)->filter(fn (string $command) => str_contains($command, 'central:debt-notices'))->values();

        $this->assertCount(2, $commands);
        $this->assertStringEndsWith('--in-company=test', $commands[0]);
        $this->assertStringEndsWith('--in-company=other', $commands[1]);
    }

    public function test_the_servers_own_tasks_run_once_in_the_home_company(): void
    {
        $events = collect(app(Schedule::class)->events());

        foreach (['central:backup', 'central:health', 'central:birthdays'] as $command) {
            $found = $events->filter(fn ($event) => str_contains((string) $event->command, $command))->values();
            $this->assertCount(1, $found, $command);
            $this->assertStringEndsWith('--in-company=test', (string) $found[0]->command);
        }
        $this->assertCount(1, $events->filter(fn ($event) => str_starts_with((string) $event->description, 'ops-heartbeat')));
    }
}
