<?php

declare(strict_types=1);

namespace Tests\Feature\Client;

use App\Client\Seeders\PaymentTermSeeder;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Domain\Sales\CreditCheck;
use App\Models\Company\PaymentTerm;
use App\Models\Sales\SalesInvoice;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/**
 * Keuangan's longer terms: Net 60, Net 90 and Net 120 sit beside Net 30. A
 * term is counted from the acceptance like any other, and the notice and the
 * freeze keep their own days: Net 120 is told on its due day, no term freezes
 * before it is due.
 */
class PaymentTermsTest extends TestCase
{
    use OrderFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 50, date: '2026-05-01');
        app(Preferensi::class)->setMany([PreferensiKey::CreditNoticeDays->value => 120, PreferensiKey::CreditFreezeDays->value => 150]);
    }

    public function test_net_60_90_and_120_are_seeded_once(): void
    {
        $this->seed(PaymentTermSeeder::class);
        $this->seed(PaymentTermSeeder::class);

        $this->assertSame(60, (int) PaymentTerm::query()->where('name', 'Net 60')->sole()->due_days);
        $this->assertSame(90, (int) PaymentTerm::query()->where('name', 'Net 90')->sole()->due_days);
        $this->assertSame(120, (int) PaymentTerm::query()->where('name', 'Net 120')->sole()->due_days);
        $this->assertFalse(PaymentTerm::query()->whereIn('name', ['Net 60', 'Net 90', 'Net 120'])->where('is_default', true)->exists(), 'Net 30 stays the default');
        $this->assertLessThan((int) app(Preferensi::class)->get(PreferensiKey::CreditFreezeDays), (int) PaymentTerm::query()->max('due_days'), 'no term reaches the freeze');
    }

    public function test_a_net_90_invoice_is_due_ninety_days_after_its_acceptance_and_freezes_only_after_150(): void
    {
        $this->seed(PaymentTermSeeder::class);
        $net90 = PaymentTerm::query()->where('name', 'Net 90')->sole();
        $this->customer->updateQuietly(['payment_term_id' => $net90->id]);

        $order = $this->order(1);
        $this->assertTrue(app(ApprovalEngine::class)->approve($order, $this->marketing));
        $line = $order->lines()->first();
        $this->actingAs($this->owner);
        $invoice = SalesInvoice::query()->create(['number' => 'INV-90', 'trans_date' => today()->subDays(140)->toDateString(), 'customer_id' => $this->customer->id, 'branch_id' => $this->customer->branch_id, 'taxable' => true, 'inclusive_tax' => false,
            'payment_term_id' => $net90->id, 'created_by' => $this->owner->id]);
        $invoice->lines()->create(['sort' => 0, 'item_id' => $line->item_id, 'quantity' => 1, 'unit_id' => $line->unit_id, 'base_quantity' => 1, 'unit_price' => $line->unit_price, 'tax_code_id' => $line->tax_code_id,
            'warehouse_id' => $this->gudangJakarta->id, 'source_line_type' => 'sales_order_line', 'source_line_id' => $line->id]);
        $invoice->refreshTotal();
        $this->docs->created($invoice);
        $invoice = $invoice->fresh();

        $this->assertSame(today()->subDays(50)->toDateString(), $invoice->due_date->toDateString(), 'Net 90 counted from the acceptance 140 days ago');
        $check = app(CreditCheck::class);
        $this->assertTrue($check->needsNotice($this->customer), 'the notice comes at 120 days, whatever the term');
        $check->assert($this->customer->fresh(), 100);

        $invoice->forceFill(['accepted_at' => today()->subDays(151)->toDateString()])->saveQuietly();
        $this->expectExceptionMessage('frozen');
        $check->assert($this->customer->fresh(), 100);
    }
}
