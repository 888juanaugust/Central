<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use App\Client\Domain\Companies\Console\AdoptCompanies;
use App\Client\Domain\Companies\Console\MigrateCompanies;
use App\Client\Domain\Companies\Console\WipeCompanies;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Connection;
use Illuminate\Database\Console\Migrations\MigrateCommand;
use Illuminate\Database\Console\WipeCommand;
use Illuminate\Support\ServiceProvider;

/**
 * Several companies in one database (docs/superpowers/specs/2026-12-23-several-companies-design.md):
 * the connection that can change schemas, the migrator that knows which
 * migrations build which schema, and `migrate` and `db:wipe` for both.
 */
final class CompaniesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        Connection::resolverFor('pgsql', fn ($pdo, string $database, string $prefix, array $config) => new CentralPostgresConnection($pdo, $database, $prefix, $config));

        $this->app->extend('migrator', fn ($migrator, $app) => new CompanyMigrator($app['migration.repository'], $app['db'], $app['files'], $app['events']));
        $this->app->extend(MigrateCommand::class, fn ($command, $app) => new MigrateCompanies($app['migrator'], $app[Dispatcher::class]));
        $this->app->extend(WipeCommand::class, fn () => new WipeCompanies);
        $this->app->singleton(CompanyContext::class);
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(SharedSchema::path());
        if ($this->app->runningInConsole()) {
            $this->commands([AdoptCompanies::class]);
        }
    }
}
