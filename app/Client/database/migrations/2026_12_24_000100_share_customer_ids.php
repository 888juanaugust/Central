<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The company's customers, contacts and addresses take their ids from the shared sequences, so a
// customer mirrored into every company keeps one id. Each sequence is moved past the ids this
// company already holds; it never moves back.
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
            $this->passOwnIds($table, $sequence);
            DB::statement("ALTER TABLE {$table} ALTER COLUMN id SET DEFAULT nextval('{$sequence}')");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            DB::statement("ALTER TABLE {$table} ALTER COLUMN id SET DEFAULT nextval('{$table}_id_seq')");
        }
    }

    private function passOwnIds(string $table, string $sequence): void
    {
        $highest = (int) DB::table($table)->max('id');
        $state = DB::selectOne("SELECT last_value, is_called FROM {$sequence}");
        $drawn = $state->is_called ? (int) $state->last_value : 0;
        if ($highest > $drawn) {
            DB::select('SELECT setval(?, ?, true)', [$sequence, $highest]);
        }
    }
};
