<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// A customer is one record in every company, with the same id everywhere: its id, and the ids of
// its contacts and addresses, come from these sequences, which every company's tables draw from
// (2026_12_24_000100_share_customer_ids).
return new class extends Migration
{
    public function up(): void
    {
        foreach (['customer_id_seq', 'customer_contact_id_seq', 'customer_address_id_seq'] as $sequence) {
            DB::statement("CREATE SEQUENCE IF NOT EXISTS shared.{$sequence}");
        }
    }

    public function down(): void
    {
        foreach (['customer_id_seq', 'customer_contact_id_seq', 'customer_address_id_seq'] as $sequence) {
            DB::statement("DROP SEQUENCE IF EXISTS shared.{$sequence}");
        }
    }
};
