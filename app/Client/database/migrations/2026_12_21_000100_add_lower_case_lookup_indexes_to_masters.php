<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The master imports look a row up by its number, or by its name, without regard to case
 * (DuplicateRow). Without these, every row of a ten-thousand-line stock report scanned the whole
 * items table.
 */
return new class extends Migration
{
    private const TABLES = ['items', 'customers', 'vendors', 'employees'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("create index if not exists {$table}_lower_number_index on {$table} (lower(number))");
            DB::statement("create index if not exists {$table}_lower_name_index on {$table} (lower(name))");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("drop index if exists {$table}_lower_number_index");
            DB::statement("drop index if exists {$table}_lower_name_index");
        }
    }
};
