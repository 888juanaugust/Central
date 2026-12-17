<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A return claim the buyer files from the portal: who filed it there, and the photos that come with it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('return_claims', function (Blueprint $table): void {
            $table->foreignId('customer_user_id')->nullable()->after('filed_by')->constrained('customer_users')->nullOnDelete();
        });
        Schema::create('return_claim_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('return_claim_id')->constrained('return_claims')->cascadeOnDelete();
            $table->string('path', 255);
            $table->string('original_name', 255)->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('return_claim_photos');
        Schema::table('return_claims', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('customer_user_id');
        });
    }
};
