<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies\Console;

use App\Client\Domain\Companies\Company;
use App\Client\Domain\Companies\CompanyMigrator;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Database\Console\Migrations\MigrateCommand;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Schema;

/**
 * `php artisan migrate` for several companies: the shared schema first, then
 * every company's schema in turn (or the one `--company` names), each with
 * its own migrations table. `--seed` seeds each company.
 */
final class MigrateCompanies extends MigrateCommand
{
    public function __construct(Migrator $migrator, Dispatcher $dispatcher)
    {
        $this->signature .= '
                {--company= : Migrate the shared schema and this company only}';

        parent::__construct($migrator, $dispatcher);
    }

    protected function runMigrations()
    {
        /** @var CompanyMigrator $migrator */
        $migrator = $this->migrator;

        $migrator->usingConnection($this->option('database'), function () use ($migrator): void {
            $migrator->inSchema(null, function (): void {
                $this->components->info(__('Shared schema'));
                $this->migrateHere(seed: false);
            });

            if (! Schema::hasTable('shared.companies')) {
                return;
            }
            $slug = $this->option('company');
            $companies = Company::query()->when($slug, fn ($query) => $query->where('slug', $slug))->orderByDesc('is_home')->orderBy('sort')->orderBy('id')->get();
            if ($slug && $companies->isEmpty()) {
                throw new \InvalidArgumentException("No company has the slug {$slug}.");
            }
            foreach ($companies as $company) {
                $migrator->inSchema($company->schema, function () use ($company): void {
                    $this->components->info($company->name.' ('.$company->schema.')');
                    $this->migrateHere(seed: true);
                });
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
