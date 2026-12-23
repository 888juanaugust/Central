<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Companies;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CompanySchemasTest extends TestCase
{
    private function tableIn(string $schema, string $table): bool
    {
        return (bool) DB::scalar('select exists (select 1 from pg_tables where schemaname = ? and tablename = ?)', [$schema, $table]);
    }

    public function test_shared_tables_live_once(): void
    {
        foreach (['users', 'sessions', 'companies', 'company_user', 'cache'] as $table) {
            $this->assertTrue($this->tableIn('shared', $table), "shared.{$table}");
            $this->assertFalse($this->tableIn('company_test', $table), "company_test.{$table}");
            $this->assertFalse($this->tableIn('company_other', $table), "company_other.{$table}");
        }
    }

    public function test_company_tables_live_per_company(): void
    {
        foreach (['items', 'access_groups', 'audit_logs', 'stock_reservations'] as $table) {
            $this->assertTrue($this->tableIn('company_test', $table), "company_test.{$table}");
            $this->assertTrue($this->tableIn('company_other', $table), "company_other.{$table}");
            $this->assertFalse($this->tableIn('shared', $table), "shared.{$table}");
        }
    }

    public function test_each_schema_records_its_own_migrations(): void
    {
        $ran = fn (string $schema): array => DB::table($schema.'.migrations')->pluck('migration')->all();

        $this->assertContains('2026_10_04_000210_create_access_tables', $ran('company_other'));
        $this->assertNotContains('0001_01_01_000000_create_users_table', $ran('company_other'));
        $this->assertContains('0001_01_01_000000_create_users_table', $ran('shared'));
        $this->assertContains('2026_12_23_000100_create_companies_tables', $ran('shared'));
        $this->assertNotContains('2026_10_04_000210_create_access_tables', $ran('shared'));
    }

    public function test_the_access_migration_adds_its_columns_to_users_once(): void
    {
        $columns = DB::table('information_schema.columns')->where('table_name', 'users')->where('column_name', 'app_authentication_secret')->pluck('table_schema')->all();

        $this->assertSame(['shared'], $columns);
    }

    public function test_trigger_functions_live_per_company(): void
    {
        $schemas = DB::table('pg_proc')->join('pg_namespace', 'pg_namespace.oid', '=', 'pg_proc.pronamespace')->where('proname', 'ledger_append_only')->orderBy('nspname')->pluck('nspname')->all();

        $this->assertSame(['company_other', 'company_test'], $schemas);
    }

    public function test_a_company_table_refers_to_the_shared_logins(): void
    {
        $target = DB::scalar("select confrelid::regclass::text from pg_constraint where conrelid = 'company_other.access_group_users'::regclass and contype = 'f' and confrelid::regclass::text like '%users'");

        $this->assertSame('users', $target); // shared.users, reached through the search path
        $this->assertSame('shared', DB::scalar("select relnamespace::regnamespace::text from pg_class where oid = 'users'::regclass"));
    }

    public function test_migrate_twice_changes_nothing(): void
    {
        $before = [DB::table('shared.migrations')->count(), DB::table('company_test.migrations')->count(), DB::table('company_other.migrations')->count()];

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        $this->assertSame($before, [DB::table('shared.migrations')->count(), DB::table('company_test.migrations')->count(), DB::table('company_other.migrations')->count()]);
    }
}
