<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Customer points, one balance and one set of settings for every company (the shared schema):
 * the Owner's settings, each change from its date, and the ledger of what each customer earned,
 * lost and used, which names the company and the document of every line. Both are append-only:
 * a new setting stands beside the old one, and a wrong ledger row is reversed by another row.
 */
return new class extends Migration
{
    private const TABLES = ['customer_point_settings', 'customer_point_entries'];

    public function up(): void
    {
        Schema::create('customer_point_settings', function (Blueprint $table) {
            $table->id();
            $table->date('starts_on')->index();
            $table->boolean('enabled');
            $table->bigInteger('purchase_per_point')->nullable(); // rupiah before tax
            $table->bigInteger('value_per_point')->nullable(); // rupiah
            $table->smallInteger('return_percent')->default(100);
            $table->smallInteger('months')->default(12);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
        });
        DB::statement('alter table customer_point_settings add constraint customer_point_settings_amounts check (not enabled or (coalesce(purchase_per_point, 0) > 0 and coalesce(value_per_point, 0) > 0))');

        Schema::create('customer_point_entries', function (Blueprint $table) {
            $table->id();
            // Customers live in each company, under one id everywhere: no foreign key can name them all.
            $table->unsignedBigInteger('customer_id');
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->string('kind', 12); // earned | taken_back | used | given_back | corrected
            $table->bigInteger('points'); // signed; at a low rate one invoice of billions gives billions
            $table->date('entry_date');
            $table->date('expires_on')->nullable();
            $table->string('lot', 80)->index(); // what expires together
            $table->string('source_type', 40)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('source_number', 60)->nullable();
            $table->bigInteger('rate')->nullable(); // the rate or the value of the day
            $table->string('reason')->nullable();
            $table->foreignId('reverses_id')->nullable()->unique()->constrained('customer_point_entries')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->index(['customer_id', 'entry_date']);
            $table->index(['company_id', 'source_type', 'source_id']);
        });
        DB::statement('alter table customer_point_entries add constraint customer_point_entries_points check (points <> 0)');

        foreach (self::TABLES as $table) {
            DB::unprepared(<<<SQL
                CREATE FUNCTION {$table}_append_only() RETURNS trigger AS \$\$
                BEGIN
                    RAISE EXCEPTION '{$table} is append-only';
                END;
                \$\$ LANGUAGE plpgsql;
                CREATE TRIGGER {$table}_no_update BEFORE UPDATE OR DELETE ON {$table}
                    FOR EACH ROW EXECUTE FUNCTION {$table}_append_only();
                CREATE TRIGGER {$table}_no_truncate BEFORE TRUNCATE ON {$table}
                    FOR EACH STATEMENT EXECUTE FUNCTION {$table}_append_only();
            SQL);
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $table) {
            Schema::dropIfExists($table);
            DB::unprepared("DROP FUNCTION IF EXISTS {$table}_append_only();");
        }
    }
};
