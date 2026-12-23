<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use Illuminate\Database\PostgresConnection;

/**
 * The PostgreSQL connection with a search path that can change while it is
 * open (a company opened, a migration run in the shared schema) and a schema
 * builder that leaves shared tables alone while a company's schema is built.
 */
final class CentralPostgresConnection extends PostgresConnection
{
    public function getSchemaBuilder()
    {
        if (is_null($this->schemaGrammar)) {
            $this->useDefaultSchemaGrammar();
        }

        return new CompanySchemaBuilder($this);
    }

    /** Point the open connection at other schemas; the config follows, so a reconnect keeps them. */
    public function useSearchPath(string $path): void
    {
        $this->config['search_path'] = $path;
        $this->statement('set search_path to '.$path);
    }

    public function searchPath(): string
    {
        return (string) ($this->config['search_path'] ?? 'public');
    }

    /** The schema new tables go to: the first one of the search path. */
    public function firstSchema(): string
    {
        return trim(explode(',', $this->searchPath())[0], " \"'");
    }

    public function inCompanySchema(): bool
    {
        return str_starts_with($this->firstSchema(), SharedSchema::COMPANY_PREFIX);
    }
}
