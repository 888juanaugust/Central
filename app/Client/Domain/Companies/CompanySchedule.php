<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use App\Modules\ModuleRegistry;
use App\Modules\ModuleSchedule;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Throwable;

/**
 * Every module's scheduled tasks once per active company: each registered with
 * the company open (so a time read from its preferences is its own), each
 * command run with `--in-company=<slug>`, each callback run with the company open,
 * each with its own overlap lock and its own module switch.
 */
final class CompanySchedule extends ModuleSchedule
{
    public function __construct(private readonly CompanyContext $context) {}

    public function register(Schedule $schedule): void
    {
        try {
            $companies = Company::query()->where('is_active', true)->orderByDesc('is_home')->orderBy('sort')->orderBy('id')->get();
        } catch (Throwable) {
            return; // no shared schema yet: nothing to schedule
        }

        foreach ($companies as $company) {
            $this->context->run($company, function () use ($schedule, $company): void {
                foreach (app(ModuleRegistry::class)->all() as $module) {
                    $enabled = fn (): bool => $this->context->run($company, fn (): bool => app(ModuleRegistry::class)->isEnabled($module::key()));
                    foreach ($this->registerModule($schedule, $module, $enabled) as $event) {
                        $this->scope($event, $company);
                    }
                }
            });
        }
    }

    private function scope(Event $event, Company $company): void
    {
        if (! $event instanceof CallbackEvent) {
            $event->command .= ' --in-company='.$company->slug;

            return;
        }
        $event->name(($event->description ?? 'task').' ['.$company->slug.']');
        $before = null;
        $event->before(function () use ($company, &$before): void {
            $before = $this->context->current();
            $this->context->open($company);
        });
        $event->after(function () use (&$before): void {
            $before === null ? $this->context->close() : $this->context->open($before);
        });
    }
}
