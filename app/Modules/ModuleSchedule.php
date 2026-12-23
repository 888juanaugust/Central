<?php

declare(strict_types=1);

namespace App\Modules;

use Closure;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

/**
 * Each module's scheduled tasks, registered on the schedule with a check that
 * runs them only while the module is on. A layer that keeps several sets of
 * books (Central's companies) replaces this binding to register them once per
 * set.
 */
class ModuleSchedule
{
    public function register(Schedule $schedule): void
    {
        foreach (app(ModuleRegistry::class)->all() as $module) {
            $this->registerModule($schedule, $module, fn (): bool => app(ModuleRegistry::class)->isEnabled($module::key()));
        }
    }

    /**
     * @param  class-string<Module>  $module
     * @param  Closure(): bool  $enabled
     * @return list<Event> the events the module added
     */
    protected function registerModule(Schedule $schedule, string $module, Closure $enabled): array
    {
        $before = count($schedule->events());
        $module::schedule($schedule);
        $events = array_values(array_slice($schedule->events(), $before));
        foreach ($events as $event) {
            $event->when($enabled);
        }

        return $events;
    }
}
