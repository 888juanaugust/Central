<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The acceptance is now the day the goods were delivered (the surat jalan), not
 * the order's approval. accepted_at is a cache of the documents: clearing it lets
 * every invoice stamp its acceptance again, from its deliveries, the next time
 * it is read. No document changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('sales_invoices')->whereNotNull('accepted_at')->update(['accepted_at' => null]);
    }

    public function down(): void
    {
        // The stamps re-derive on their own; nothing to restore.
    }
};
