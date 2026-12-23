<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use Throwable;

/**
 * What belongs to the server, not to a company: the scheduler's heartbeat,
 * the nightly dump and its record, the health sweep. Those run once, in the
 * home company (CompanySchedule::ONCE), so they are read there too, whichever
 * company the Owner has open.
 */
final class ServerWide
{
    public static function read(callable $callback): mixed
    {
        $context = app(CompanyContext::class);
        if ($context->current() === null || $context->current()->is_home) {
            return $callback();
        }
        try {
            $home = Company::home();
        } catch (Throwable) {
            return $callback(); // the database check reports a database that cannot answer
        }

        return $context->run($home, fn () => $callback());
    }
}
