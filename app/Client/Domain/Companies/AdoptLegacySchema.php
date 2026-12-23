<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Turns a single-company database into the first company of several, in one
 * transaction: the schema that held everything becomes the company's schema
 * as it is (rows, ids, numbers, triggers, files untouched), the shared tables
 * move out of it into the shared schema with their rows, sequences and the
 * foreign keys that point at them, and every login is assigned to the company.
 */
final class AdoptLegacySchema
{
    public function __construct(private readonly CompanyContext $companies) {}

    public function run(string $legacy, string $shared, string $target, string $slug, string $name): Company
    {
        $db = DB::connection();
        if (! $db instanceof CentralPostgresConnection) {
            throw new RuntimeException(__('Several companies need the PostgreSQL connection.'));
        }
        if ($this->schemaExists($shared)) {
            throw new RuntimeException(__('The schema :shared exists already: this database has been adopted.', ['shared' => $shared]));
        }
        if ($this->schemaExists($target)) {
            throw new RuntimeException(__('The schema :target exists already.', ['target' => $target]));
        }
        if (! $this->tableExists($legacy, 'users')) {
            throw new RuntimeException(__('The schema :legacy holds no users table: nothing to adopt.', ['legacy' => $legacy]));
        }

        $before = $db->searchPath();

        try {
            return DB::transaction(function () use ($db, $legacy, $shared, $target, $slug, $name): Company {
                $db->statement(sprintf('alter schema "%s" rename to "%s"', $legacy, $target));
                $db->statement(sprintf('create schema "%s"', $shared));
                foreach (SharedSchema::TABLES as $table) {
                    if ($this->tableExists($target, $table)) {
                        $db->statement(sprintf('alter table "%s"."%s" set schema "%s"', $target, $table, $shared));
                    }
                }
                $db->statement(sprintf('create schema "%s"', $legacy));

                // The shared schema's migrations table: what already ran in the single schema, then what is new.
                $db->statement(sprintf('create table "%s".migrations (id serial primary key, migration varchar(255) not null, batch integer not null)', $shared));
                $ran = DB::table($target.'.migrations')->whereIn('migration', SharedSchema::MIGRATIONS)->get(['migration', 'batch']);
                DB::table($shared.'.migrations')->insert($ran->map(fn ($row) => ['migration' => $row->migration, 'batch' => $row->batch])->all());

                $db->useSearchPath('"'.$shared.'"');
                $migrator = app('migrator');
                $migrator->run($migrator->migrationPaths());

                $company = new Company;
                $company->setTable($shared.'.companies');
                $company->fill(['slug' => $slug, 'name' => $name, 'schema' => $target, 'storage_root' => null, 'sort' => 0, 'is_active' => true, 'is_home' => true])->save();
                $now = now();
                DB::table($shared.'.company_user')->insert(
                    DB::table($shared.'.users')->pluck('id')->map(fn ($id) => ['company_id' => $company->id, 'user_id' => $id, 'created_at' => $now])->all(),
                );

                return $company;
            });
        } finally {
            $db->useSearchPath($before);
        }
    }

    private function schemaExists(string $schema): bool
    {
        return (bool) DB::scalar('select exists (select 1 from pg_namespace where nspname = ?)', [$schema]);
    }

    private function tableExists(string $schema, string $table): bool
    {
        return (bool) DB::scalar('select exists (select 1 from pg_tables where schemaname = ? and tablename = ?)', [$schema, $table]);
    }
}
