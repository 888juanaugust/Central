<?php

use App\Client\Domain\Companies\SharedIds;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The company's customers, contacts and addresses take their ids from the shared sequences, so a
// customer mirrored into every company keeps one id. Each sequence is moved past every id this
// company gave out, deleted rows' included; it never moves back.
return new class extends Migration
{
    private const TABLES = [
        'customers' => 'shared.customer_id_seq',
        'customer_contacts' => 'shared.customer_contact_id_seq',
        'customer_addresses' => 'shared.customer_address_id_seq',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => $sequence) {
            SharedIds::passOwnIds($table, $sequence);
            DB::statement("ALTER TABLE {$table} ALTER COLUMN id SET DEFAULT nextval('{$sequence}')");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table => $sequence) {
            $own = SharedIds::ownSequence($table) ?? "{$table}_id_seq";
            // Back on its own sequence, past every id the shared one gave out.
            $highest = max((int) DB::table($table)->max('id'), SharedIds::drawn($sequence), SharedIds::drawn($own));
            if ($highest > 0) {
                DB::select('SELECT setval(?, ?, true)', [$own, $highest]);
            }
            DB::statement("ALTER TABLE {$table} ALTER COLUMN id SET DEFAULT nextval('{$own}')");
        }
    }
};
