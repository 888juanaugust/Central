<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Permintaan Otorisasi: what a member of staff asks the Owner to allow — the
 * delete of a sales invoice, or a change to the key data of a customer or an
 * item — and the Owner's decision. The asked changes are encrypted, since a
 * tax ID may be among them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('authorization_requests', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 30);
            $table->string('subject_type', 60);
            $table->unsignedBigInteger('subject_id');
            $table->string('subject_label', 255);
            $table->text('changes')->nullable();
            $table->text('reason')->nullable();
            $table->string('status', 20)->default('waiting');
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->timestamps();
            $table->index(['subject_type', 'subject_id']);
            $table->index('status');
        });
        // One delete asked at a time per document.
        DB::statement("create unique index authorization_requests_one_waiting_delete on authorization_requests (subject_type, subject_id) where status = 'waiting' and kind = 'delete_invoice'");
    }

    public function down(): void
    {
        Schema::dropIfExists('authorization_requests');
    }
};
