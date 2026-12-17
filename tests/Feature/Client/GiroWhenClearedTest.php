<?php

namespace Tests\Feature\Client;

use App\Client\Domain\Debt\CollectionDesk;
use App\Domain\CashBank\GiroService;
use App\Domain\Documents\Accounts;
use App\Domain\Documents\PaymentMethod;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Domain\Shared\Enums\AccountType;
use App\Models\GeneralLedger\Account;
use App\Models\GeneralLedger\JournalLine;
use App\Models\GeneralLedger\Posting;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesReceipt;
use App\Models\Settlement\PaymentAllocation;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** With the Business Rules switch on, a customer's giro pays nothing until the bank honours it. */
class GiroWhenClearedTest extends TestCase
{
    use OrderFlow;

    private int $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 20, date: '2026-10-01');
        $this->bank = Account::query()->ofType(AccountType::CashBank)->orderBy('no')->value('id');
    }

    private function receiptByGiro(SalesInvoice $invoice, string $no): SalesReceipt
    {
        $this->actingAs($this->finance);
        $receipt = SalesReceipt::query()->create(['number' => 'CB-'.$no, 'trans_date' => '2026-10-17', 'customer_id' => $this->customer->id, 'branch_id' => $invoice->branch_id, 'bank_account_id' => $this->bank,
            'payment_method' => PaymentMethod::Cheque, 'cheque_no' => $no, 'cheque_date' => '2026-10-24', 'amount' => 0, 'created_by' => $this->finance->id]);
        $receipt->lines()->create(['sort' => 0, 'receivable_type' => 'sales_invoice', 'receivable_id' => $invoice->id, 'amount' => (int) $invoice->total, 'discount' => 0]);
        $receipt->refreshTotal();
        $this->docs->created($receipt);
        $this->actingAs($this->owner);

        return $receipt->fresh();
    }

    private function lines(SalesReceipt $receipt): int
    {
        $posting = Posting::active()->where('posting_key', $receipt->postingKey())->first();

        return $posting === null ? 0 : JournalLine::query()->where('posting_id', $posting->id)->count();
    }

    public function test_off_by_default_the_giro_settles_on_saving_as_before(): void
    {
        $invoice = $this->invoice(2);
        $this->receiptByGiro($invoice, 'GR-1');

        $this->assertSame('paid', $invoice->fresh()->payment_status);
    }

    public function test_when_on_the_invoice_stays_open_until_the_giro_clears_then_settles_on_that_day(): void
    {
        app(Preferensi::class)->set(PreferensiKey::GiroSettlesWhenCleared, true);
        $invoice = $this->invoice(2);
        $receipt = $this->receiptByGiro($invoice, 'GR-2');

        $this->assertSame('unpaid', $invoice->fresh()->payment_status, 'a giro in hand is not money yet');
        $this->assertSame(0, $this->lines($receipt), 'nothing posts while the giro is outstanding');
        $this->assertSame(0, PaymentAllocation::query()->count());
        $this->assertSame('GR-2', app(CollectionDesk::class)->giroInHand($invoice)?->number, 'the collection desk shows the giro Finance waits on');

        app(GiroService::class)->clear($receipt->giro, '2026-10-24');

        $this->assertSame('paid', $invoice->fresh()->payment_status);
        $posting = Posting::active()->where('posting_key', $receipt->postingKey())->firstOrFail();
        $this->assertSame('2026-10-24', $posting->trans_date->toDateString(), 'settled on the day the bank honoured it');
        $this->assertSame((int) $invoice->total, (int) JournalLine::query()->where('posting_id', $posting->id)->where('account_id', $this->bank)->sum('debit'), 'straight to the bank');
        $this->assertSame((int) JournalLine::query()->sum('debit'), (int) JournalLine::query()->sum('credit'));
        $this->assertSame(0, (int) JournalLine::query()->where('account_id', Accounts::giroReceivable())->sum('debit'), 'no giro receivable leg');
    }

    public function test_when_on_a_bounced_giro_leaves_the_invoice_open_with_nothing_to_reverse(): void
    {
        app(Preferensi::class)->set(PreferensiKey::GiroSettlesWhenCleared, true);
        $invoice = $this->invoice(2);
        $receipt = $this->receiptByGiro($invoice, 'GR-3');

        app(GiroService::class)->bounce($receipt->giro, '2026-10-25', 'Dana tidak cukup');

        $this->assertSame('unpaid', $invoice->fresh()->payment_status);
        $this->assertSame(0, $this->lines($receipt->fresh()), 'the receipt never posted');
        $giroPosting = Posting::active()->where('posting_key', $receipt->giro->postingKey())->first();
        $this->assertSame(0, $giroPosting === null ? 0 : JournalLine::query()->where('posting_id', $giroPosting->id)->count(), 'nothing to reverse');
    }
}
