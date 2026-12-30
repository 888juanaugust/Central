<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The photos of the visit a salesperson adds to a check-in. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('check_in_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('check_in_id')->constrained('check_ins')->cascadeOnDelete();
            $table->string('path', 255);
            $table->string('original_name', 255)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('check_in_photos');
    }
};
