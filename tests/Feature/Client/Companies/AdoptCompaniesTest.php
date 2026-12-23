<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Companies;

use App\Client\Domain\Companies\AdoptLegacySchema;
use App\Client\Domain\Companies\SharedSchema;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class AdoptCompaniesTest extends TestCase
{
    /** A small single-company database, as the schema `public` held before several companies. */
    private function legacyFixture(): void
    {
        DB::unprepared(<<<'SQL'
            create schema legacy_fixture;
            create table legacy_fixture.migrations (id serial primary key, migration varchar(255) not null, batch integer not null);
            create table legacy_fixture.users (id bigserial primary key, name varchar(255) not null, email varchar(255) not null unique, email_verified_at timestamp, password varchar(255) not null, remember_token varchar(100), created_at timestamp, updated_at timestamp, access_type varchar(255) not null default 'operator', phone varchar(255), is_active boolean not null default true, locale varchar(255), password_change_required boolean not null default false, app_authentication_secret text, app_authentication_recovery_codes text);
            create table legacy_fixture.sessions (id varchar(255) primary key, user_id bigint, ip_address varchar(45), user_agent text, payload text not null, last_activity integer not null);
            create table legacy_fixture.items (id bigserial primary key, number varchar(255) not null, created_by bigint references legacy_fixture.users (id));
            create table legacy_fixture.audit_logs (id bigserial primary key, action varchar(255) not null);
            create function legacy_fixture.ledger_append_only() returns trigger as $$ begin raise exception 'append only'; end; $$ language plpgsql;
            create trigger audit_logs_append_only before update or delete on legacy_fixture.audit_logs for each row execute function legacy_fixture.ledger_append_only();
            insert into legacy_fixture.users (id, name, email, password) values (7, 'Owner', 'owner@example.test', 'x'), (9, 'Sales', 'sales@example.test', 'x');
            select setval('legacy_fixture.users_id_seq', 9);
            insert into legacy_fixture.items (number, created_by) values ('YH-001', 9);
            insert into legacy_fixture.audit_logs (action) values ('created');
            SQL);
        $rows = array_map(fn (string $name) => ['migration' => $name, 'batch' => 1], [...SharedSchema::MIGRATIONS, '2026_10_04_000210_create_access_tables']);
        DB::table('legacy_fixture.migrations')->insert($rows);
    }

    public function test_adopts_a_single_company_schema(): void
    {
        $this->legacyFixture();

        $company = app(AdoptLegacySchema::class)->run('legacy_fixture', 'adopt_shared', 'company_adopted', 'adopted', 'PT Contoh');

        $this->assertSame(['adopted', 'company_adopted', true], [$company->slug, $company->schema, $company->is_home]);
        // the logins moved to the shared schema with their ids and sequence; the company's tables stayed
        $this->assertSame([7, 9], DB::table('adopt_shared.users')->orderBy('id')->pluck('id')->all());
        $this->assertSame(10, (int) DB::scalar("select nextval('adopt_shared.users_id_seq')"));
        $this->assertSame('YH-001', DB::table('company_adopted.items')->value('number'));
        $this->assertSame(0, (int) DB::scalar("select count(*) from pg_tables where schemaname = 'company_adopted' and tablename in ('users', 'sessions')"));
        // the company's foreign key now points at the shared logins
        $this->assertSame('adopt_shared.users', DB::scalar("select confrelid::regclass::text from pg_constraint where conrelid = 'company_adopted.items'::regclass and contype = 'f'"));
        // the empty schema is back; the shared schema has its own tables and migrations
        $this->assertSame(0, (int) DB::scalar("select count(*) from pg_tables where schemaname = 'legacy_fixture'"));
        $this->assertTrue(DB::table('adopt_shared.migrations')->where('migration', '2026_12_23_000100_create_companies_tables')->exists());
        $this->assertTrue(DB::table('adopt_shared.migrations')->where('migration', '0001_01_01_000000_create_users_table')->exists());
        // every login is assigned to the company
        $this->assertSame([7, 9], DB::table('adopt_shared.company_user')->where('company_id', $company->id)->orderBy('user_id')->pluck('user_id')->all());
        // the search path is what it was
        $this->assertSame('company_test', DB::scalar('select current_schema()'));

        // the append-only trigger still holds
        $this->expectException(QueryException::class);
        DB::table('company_adopted.audit_logs')->update(['action' => 'changed']);
    }

    public function test_a_second_run_is_refused(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('has been adopted');

        app(AdoptLegacySchema::class)->run('public', 'shared', 'company_again', 'again', 'Again');
    }

    public function test_if_needed_does_nothing_on_a_database_already_adopted(): void
    {
        $this->artisan('central:adopt-companies', ['--if-needed' => true])
            ->expectsOutputToContain('Nothing to adopt')
            ->assertSuccessful();
    }

    public function test_migrate_waits_for_the_adoption(): void
    {
        // A database from before several companies: logins in public, no company registered.
        DB::statement('create table public.users (id bigint)');
        DB::statement('alter table shared.companies rename to companies_away');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Run php artisan central:adopt-companies first');

        $this->artisan('migrate');
    }
}
