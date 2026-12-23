<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\PostgresBuilder;

/**
 * While a company's schema is open, a blueprint on a shared table (one base
 * migration builds the access tables and adds columns to `users` in one go)
 * changes nothing: the shared schema's own migrations build those tables, once.
 */
final class CompanySchemaBuilder extends PostgresBuilder
{
    protected function build(Blueprint $blueprint)
    {
        if ($this->connection instanceof CentralPostgresConnection
            && $this->connection->inCompanySchema()
            && SharedSchema::isSharedTable($blueprint->getTable())) {
            return;
        }

        parent::build($blueprint);
    }
}
