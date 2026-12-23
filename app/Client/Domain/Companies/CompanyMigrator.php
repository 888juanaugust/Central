<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use Illuminate\Database\Migrations\Migrator;

/**
 * The migrator for a database of several schemas. Which migrations it sees
 * follows the search path of the connection it runs on: with a company's
 * schema first, every migration but the shared schema's; with any other
 * schema first (the shared one), the shared schema's. Each schema keeps its
 * own `migrations` table.
 */
final class CompanyMigrator extends Migrator
{
    public function getMigrationFiles($paths)
    {
        $shared = $this->runsOnSharedSchema();

        return array_filter(
            parent::getMigrationFiles($paths),
            fn (string $file, string $name): bool => SharedSchema::isSharedMigration($name, $file) === $shared,
            ARRAY_FILTER_USE_BOTH,
        );
    }

    /** Run $callback with the connection on the shared schema, or on a company's (created when missing). */
    public function inSchema(?string $companySchema, callable $callback, ?string $connection = null): mixed
    {
        $db = $this->resolveConnection($connection);
        if (! $db instanceof CentralPostgresConnection) {
            return $callback();
        }
        $before = $db->searchPath();
        $db->statement('create schema if not exists "'.($companySchema ?? SharedSchema::NAME).'"');
        $db->useSearchPath(SharedSchema::searchPath($companySchema));
        try {
            return $callback();
        } finally {
            $db->useSearchPath($before);
        }
    }

    /** Migrate one company's schema, as `migrate --in-company` does. */
    public function migrateCompany(Company $company, array $options = []): void
    {
        $this->inSchema($company->schema, function () use ($options): void {
            if (! $this->repositoryExists()) {
                $this->getRepository()->createRepository();
            }
            $this->run($this->migrationPaths(), $options);
        });
    }

    /** @return list<string> */
    public function migrationPaths(): array
    {
        return array_merge([database_path('migrations')], $this->paths());
    }

    private function runsOnSharedSchema(): bool
    {
        $db = $this->resolveConnection($this->connection);

        return $db instanceof CentralPostgresConnection && ! $db->inCompanySchema();
    }
}
