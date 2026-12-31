<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What customer points pay of an invoice, and what a return gives back of it: one settlement beside each such document,
 * with a line for every order whose points they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('point_settlements', function (Blueprint $table): void {
            $table->id();
            $table->string('source_type', 40); // sales_invoice | sales_return
            $table->unsignedBigInteger('source_id');
            $table->string('number', 40); // the document's
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->restrictOnDelete();
            $table->date('trans_date');
            $table->bigInteger('amount'); // rupiah
            $table->timestamps();
            $table->unique(['source_type', 'source_id']);
            $table->index(['customer_id', 'trans_date']);
        });

        Schema::create('point_settlement_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('point_settlement_id')->constrained('point_settlements')->cascadeOnDelete();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->restrictOnDelete();
            $table->foreignId('sales_invoice_id')->nullable()->constrained('sales_invoices')->restrictOnDelete(); // on a return: the invoice the goods came back from
            $table->bigInteger('points');
            $table->bigInteger('value'); // rupiah of one point
            $table->bigInteger('amount');
            $table->index('sales_order_id');
            $table->index('sales_invoice_id');
        });
        DB::statement('alter table point_settlement_lines add constraint point_settlement_lines_points_check check (points > 0)');
        DB::statement('alter table point_settlement_lines add constraint point_settlement_lines_amount_check check (amount = points * value)');
    }

    public function down(): void
    {
        Schema::dropIfExists('point_settlement_lines');
        Schema::dropIfExists('point_settlements');
    }
};
