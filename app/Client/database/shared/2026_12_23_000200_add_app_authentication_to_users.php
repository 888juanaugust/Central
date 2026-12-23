<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The authenticator-app columns of a login. A single-company database added them with the access
// tables (2026_10_04_000210); in the shared schema they come here, once.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('users', 'app_authentication_secret')) {
            return;
        }
        Schema::table('users', function (Blueprint $table) {
            $table->text('app_authentication_secret')->nullable()->after('remember_token');
            $table->text('app_authentication_recovery_codes')->nullable()->after('app_authentication_secret');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn(['app_authentication_secret', 'app_authentication_recovery_codes']));
    }
};
