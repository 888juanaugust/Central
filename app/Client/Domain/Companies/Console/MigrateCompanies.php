<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies\Console;

use App\Client\Domain\Companies\Company;
use App\Client\Domain\Companies\CompanyContext;
use App\Client\Domain\Companies\CompanyMigrator;
use App\Client\Domain\Companies\ConsoleCompany;
use App\Client\Domain\Companies\SharedSchema;
use Illuminate\Database\Console\Migrations\MigrateCommand;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * `php artisan migrate` for several companies: the shared schema first, then
 * every company's schema in turn (or the one the global `--in-company` names), each with
 * its own migrations table. `--seed` seeds each company.
 */
final class MigrateCompanies extends MigrateCommand
{
    protected function runMigrations()
    {
        /** @var CompanyMigrator $migrator */
        $migrator = $this->migrator;

        $migrator->usingConnection($this->option('database'), function () use ($migrator): void {
            // A database still keeping one company in `public` is adopted first; migrating it would
            // start an empty shared schema beside it and the adoption would then refuse.
            if (Schema::hasTable('public.users') && ! Schema::hasTable(SharedSchema::NAME.'.companies')) {
                throw new RuntimeException(__('This database keeps one company in the public schema. Run php artisan central:adopt-companies first (docs/DEPLOY.md, "Several companies").'));
            }
            $migrator->inSchema(null, function (): void {
                $this->components->info(__('Shared schema'));
                $this->migrateHere(seed: false);
            });

            if (! Schema::hasTable('shared.companies')) {
                return;
            }
            $slug = $this->option(ConsoleCompany::OPTION);
            $companies = Company::query()->when($slug, fn ($query) => $query->where('slug', $slug))->orderByDesc('is_home')->orderBy('sort')->orderBy('id')->get();
            if ($slug && $companies->isEmpty()) {
                throw new \InvalidArgumentException(__('No company has the slug :slug.', ['slug' => $slug]));
            }
            // Each company migrates and seeds opened, not only on its search path: a migration that
            // forgets a cached preference, or a seeder that reads the module switches, then touches
            // that company's cache, files and preferences.
            $context = app(CompanyContext::class);
            foreach ($companies as $company) {
                $context->run($company, fn () => $migrator->inSchema($company->schema, function () use ($company): void {
                    $this->components->info($company->name.' ('.$company->schema.')');
                    $this->migrateHere(seed: true);
                }));
            }
        });
    }

    private function migrateHere(bool $seed): void
    {
        $this->prepareDatabase();
        if ($this->option('schema-only')) {
            return;
        }
        $this->migrator->setOutput($this->output)->run($this->getMigrationPaths(), [
            'pretend' => $this->option('pretend'),
            'step' => $this->option('step'),
        ]);
        if ($seed && $this->option('seed') && ! $this->option('pretend')) {
            $this->call('db:seed', ['--class' => $this->option('seeder') ?: 'Database\\Seeders\\DatabaseSeeder', '--force' => true]);
        }
    }
}
