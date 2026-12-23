<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies\Console;

use App\Client\Domain\Companies\SharedSchema;
use Illuminate\Database\Console\WipeCommand;

/**
 * `php artisan db:wipe` for several companies: drops the shared schema and
 * every company's schema (and whatever a single-company database left in
 * `public`), then leaves an empty shared schema for `migrate` to fill.
 */
final class WipeCompanies extends WipeCommand
{
    protected function dropAllTables($database)
    {
        $connection = $this->laravel['db']->connection($database);
        $schemas = $connection->table('pg_namespace')
            ->where('nspname', SharedSchema::NAME)
            ->orWhere('nspname', 'like', str_replace('_', '\\_', SharedSchema::COMPANY_PREFIX).'%')
            ->pluck('nspname');
        foreach ($schemas as $schema) {
            $connection->statement('drop schema "'.$schema.'" cascade');
        }
        $connection->statement('drop schema if exists public cascade');
        $connection->statement('create schema public');
        $connection->statement('create schema "'.SharedSchema::NAME.'"');
    }
}
