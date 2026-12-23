<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// The companies kept in this Central and the logins assigned to each (the shared schema).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 32)->unique();
            $table->string('name');
            $table->string('schema', 63)->unique();
            // Relative to storage/app; null keeps the roots a single-company installation used.
            $table->string('storage_root')->nullable();
            $table->string('logo_path')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            // The company that serves the public site and the buyer portal: exactly one.
            $table->boolean('is_home')->default(false);
            $table->timestamps();
        });
        DB::statement('create unique index companies_one_home on companies (is_home) where is_home');

        Schema::create('company_user', function (Blueprint $table) {
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->primary(['company_id', 'user_id']);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_user');
        Schema::dropIfExists('companies');
    }
};
