<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

/**
 * Where a table lives. Several companies share one database: the `shared`
 * schema holds what every company has in common (the companies, the staff
 * logins and their assignments, the customers' points, sessions, the
 * queue's and the cache's tables); every other table lives once per company,
 * in `company_<slug>`, built by the same migrations. A connection's search
 * path names the open company's schema first and `shared` after it, so code
 * reads its tables by their plain names.
 */
final class SharedSchema
{
    public const NAME = 'shared';

    public const COMPANY_PREFIX = 'company_';

    /** The tables of the shared schema. Every other table is a company's. */
    public const TABLES = [
        'users', 'sessions', 'password_reset_tokens', 'failed_jobs', 'job_batches', 'jobs',
        'cache', 'cache_locks', 'companies', 'company_user', 'customer_point_settings', 'customer_point_entries',
    ];

    /** The base's migrations that build shared tables only; with app/Client/database/shared, the shared schema's migrations. */
    public const MIGRATIONS = [
        '0001_01_01_000000_create_users_table',
        '0001_01_01_000001_create_cache_table',
        '0001_01_01_000002_create_jobs_table',
        '2026_10_04_000100_add_access_columns_to_users',
        '2026_10_09_000100_add_locale_to_users',
        '2026_10_10_000200_add_password_change_required_to_users',
    ];

    public static function path(): string
    {
        return app_path('Client/database/shared');
    }

    public static function isSharedMigration(string $name, string $file): bool
    {
        return in_array($name, self::MIGRATIONS, true) || dirname((string) realpath($file)) === realpath(self::path());
    }

    public static function isSharedTable(string $table): bool
    {
        $name = str_contains($table, '.') ? substr($table, strrpos($table, '.') + 1) : $table;

        return in_array($name, self::TABLES, true);
    }

    public static function companySchema(string $slug): string
    {
        return self::COMPANY_PREFIX.$slug;
    }

    /** The search path that opens a company's schema, or the shared schema alone. */
    public static function searchPath(?string $companySchema): string
    {
        return $companySchema === null ? '"'.self::NAME.'"' : '"'.$companySchema.'", "'.self::NAME.'"';
    }
}
