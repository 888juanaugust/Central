<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A line that gives used points back names the line that used them, so no line gives back more than was used.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customer_point_entries', function (Blueprint $table) {
            $table->foreignId('gives_back_id')->nullable()->index()->constrained('customer_point_entries')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('customer_point_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('gives_back_id');
        });
    }
};
