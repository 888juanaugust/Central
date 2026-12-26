<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use App\Domain\Shared\Locales;
use App\Modules\ModuleRegistry;
use App\Modules\ModuleSchedule;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\App;
use ReflectionProperty;
use Throwable;

/**
 * Every module's scheduled tasks once per active company: each registered with
 * the company open (so a time read from its preferences is its own), each
 * command run with `--in-company=<slug>`, each callback run with the company open
 * and in its language, each with its own overlap lock and its own module switch. What watches the
 * server rather than a company's books (the heartbeat, the health sweep, the
 * nightly dump of the whole database) runs once, in the home company; so does
 * the birthday mail, since every company holds the same customer contacts.
 */
final class CompanySchedule extends ModuleSchedule
{
    /** Tasks run once, not per company: a command's name, or a callback's name. */
    public const ONCE = ['central:backup', 'central:health', 'ops-heartbeat', 'central:birthdays'];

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
                        if ($this->runsOnce($event) && ! $company->is_home) {
                            $this->drop($schedule, $event);

                            continue;
                        }
                        $this->scope($event, $company);
                    }
                }
            });
        }
    }

    private function runsOnce(Event $event): bool
    {
        if ($event instanceof CallbackEvent) {
            return in_array($event->description, self::ONCE, true);
        }
        // "php" 'artisan' central:health --alert: the command's name follows the artisan file.
        $name = preg_match("/artisan'?\\s+(\\S+)/", (string) $event->command, $match) === 1 ? $match[1] : null;

        return in_array($name, self::ONCE, true);
    }

    /** The Schedule offers no way to take an event off: its list is set back without it. */
    private function drop(Schedule $schedule, Event $event): void
    {
        $events = new ReflectionProperty(Schedule::class, 'events');
        $events->setValue($schedule, array_values(array_filter($schedule->events(), fn (Event $kept): bool => $kept !== $event)));
    }

    private function scope(Event $event, Company $company): void
    {
        if (! $event instanceof CallbackEvent) {
            $event->command .= ' --in-company='.$company->slug;

            return;
        }
        if (! $this->runsOnce($event)) {
            $event->name(($event->description ?? 'task').' ['.$company->slug.']');
        }
        $before = null;
        $spoke = null;
        $event->before(function () use ($company, &$before, &$spoke): void {
            $before = $this->context->current();
            $spoke = App::getLocale();
            $this->context->open($company);
            Locales::apply(Locales::companyDefault());
        });
        $event->after(function () use (&$before, &$spoke): void {
            $before === null ? $this->context->close() : $this->context->open($before);
            if ($spoke !== null) {
                Locales::apply($spoke);
            }
        });
    }
}
