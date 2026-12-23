<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use Illuminate\Support\Facades\DB;

/**
 * The company open in this request, job or command. Opening one points the
 * connection's search path at its schema, then the shared one, so every
 * table read by its plain name is that company's.
 */
final class CompanyContext
{
    private ?Company $current = null;

    public function open(Company $company): void
    {
        $this->usePath(SharedSchema::searchPath($company->schema));
        $this->current = $company;
    }

    /** Nothing open: only the shared tables can be reached. */
    public function close(): void
    {
        $this->usePath(SharedSchema::searchPath(null));
        $this->current = null;
    }

    public function current(): ?Company
    {
        return $this->current;
    }

    /** Run $callback with $company open, then reopen what was open before. */
    public function run(Company $company, callable $callback): mixed
    {
        $before = $this->current;
        $this->open($company);
        try {
            return $callback($company);
        } finally {
            $before === null ? $this->close() : $this->open($before);
        }
    }

    private function usePath(string $path): void
    {
        $name = config('database.default');
        config(["database.connections.{$name}.search_path" => $path]);
        $connection = DB::connection();
        if ($connection instanceof CentralPostgresConnection) {
            $connection->useSearchPath($path);
        }
    }
}
