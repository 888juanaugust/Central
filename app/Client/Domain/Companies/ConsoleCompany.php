<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use App\Domain\Shared\Locales;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Input\InputOption;
use Throwable;

/**
 * Every artisan command takes `--in-company=<slug>`. A command started from the
 * shell opens that company, or the home company; a command called while a
 * company is open (the installer's seeders, a scheduled task's) keeps it
 * unless `--in-company` names another. The commands that manage the schemas
 * themselves open none. A command that opens its company speaks that company's
 * language: nobody is signed in, and what it writes (a bell notification, a
 * stored sentence) is read on that company's screens.
 */
final class ConsoleCompany
{
    public const OPTION = 'in-company';

    /** Commands that work on the schemas, not in a company. */
    private const NONE = ['migrate', 'migrate:fresh', 'migrate:install', 'migrate:refresh', 'migrate:reset', 'migrate:rollback', 'migrate:status', 'db:wipe', 'central:adopt-companies', 'erp:install'];

    public function __construct(private readonly CompanyContext $context) {}

    public static function option(): InputOption
    {
        return new InputOption(self::OPTION, null, InputOption::VALUE_REQUIRED, 'The company to work in, by its slug (default: the open company, else the home company)');
    }

    public function starting(CommandStarting $event): void
    {
        if (in_array($event->command, self::NONE, true)) {
            return;
        }
        $slug = $event->input->getParameterOption('--'.self::OPTION, null, true);
        if ($slug === null && $this->context->current() !== null) {
            return;
        }

        try {
            if (! Schema::hasTable('shared.companies')) {
                return; // a database not yet migrated, or a single-company one before its adoption
            }
            $company = $slug === null ? Company::query()->where('is_home', true)->first() : Company::bySlug((string) $slug);
        } catch (Throwable) {
            return; // no database to reach (a build step): the command needs no company
        }
        if ($company === null) {
            if ($slug !== null) {
                throw new \InvalidArgumentException(__('No company has the slug :slug.', ['slug' => $slug]));
            }

            return;
        }
        $this->context->open($company);
        Locales::apply(Locales::companyDefault());
    }
}
