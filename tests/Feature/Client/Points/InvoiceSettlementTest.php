<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Client\Domain\Points\InvoiceSettlement;
use App\Client\Domain\Points\ReturnedGoods;
use App\Client\Domain\Points\SettledInvoice;
use App\Domain\CashBank\GiroService;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Models\Sales\SalesDownPayment;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesReceipt;
use App\Models\Sales\SalesReturn;
use Tests\Feature\Client\Support\PointsFlow;
use Tests\TestCase;

/** The day an invoice was settled and what settled it, read from the documents: an invoice of 1.665.000 (1.500.000 before tax) due 16 Nov 2026. */
final class InvoiceSettlementTest extends TestCase
{
    use PointsFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparePointsFlow();
    }

    private function read(SalesInvoice $invoice): SettledInvoice
    {
        return app(InvoiceSettlement::class)->read($invoice->fresh());
    }

    private function settledOn(SalesInvoice $invoice): ?string
    {
        return $this->read($invoice)->settledOn?->toDateString();
    }

    private function downPayment(int $total, string $on = '2026-10-17'): SalesDownPayment
    {
        $downPayment = SalesDownPayment::query()->create(['number' => 'DP-'.uniqid(), 'trans_date' => $on, 'customer_id' => $this->customer->id, 'branch_id' => $this->customer->branch_id, 'amount' => $total, 'taxable' => false, 'inclusive_tax' => false, 'created_by' => $this->owner->id]);
        $downPayment->refreshTotal();
        $this->docs->created($downPayment);

        return $downPayment->fresh();
    }

    private function billedLess(SalesDownPayment $downPayment, int $used): SalesInvoice
    {
        $invoice = $this->billed();
        $this->revise($invoice, fn (SalesInvoice $invoice) => $invoice->downPayments()->create(['sales_down_payment_id' => $downPayment->id, 'amount' => $used]));

        return $invoice->fresh();
    }

    private function payDownPayment(SalesDownPayment $downPayment, string $on, int $amount, int $discount = 0): SalesReceipt
    {
        $receipt = SalesReceipt::query()->create(['number' => 'CB-'.uniqid(), 'trans_date' => $on, 'customer_id' => $downPayment->customer_id, 'branch_id' => $downPayment->branch_id, 'bank_account_id' => $this->pay($this->billed(1), $on)->bank_account_id, 'amount' => 0, 'created_by' => $this->finance->id]);
        $receipt->lines()->create(['sort' => 0, 'receivable_type' => 'sales_down_payment', 'receivable_id' => $downPayment->id, 'amount' => $amount, 'discount' => $discount]);
        $receipt->refreshTotal();
        $this->docs->created($receipt);

        return $receipt->fresh();
    }

    private function moveDueDate(SalesInvoice $invoice, string $to, string $on): void
    {
        $this->onDay($on, fn () => $this->revise($invoice, fn (SalesInvoice $invoice) => $invoice->update(['due_date' => $to])));
    }

    public function test_paid_on_the_due_date_is_on_time_and_a_day_later_is_not(): void
    {
        $onTime = $this->billed();
        $late = $this->billed();
        $open = $this->billed();
        $this->pay($onTime, '2026-11-16');
        $this->pay($late, '2026-11-17');

        $this->assertSame(1_665_000, $onTime->total);
        $this->assertSame('2026-11-16', $this->settledOn($onTime));
        $this->assertSame('2026-11-16', $this->read($onTime)->dueOn->toDateString());
        $this->assertTrue($this->read($onTime)->onTime());
        $this->assertSame(1_665_000, $this->read($onTime)->money);
        $this->assertSame(0, $this->read($onTime)->lowering);
        $this->assertSame('2026-11-17', $this->settledOn($late));
        $this->assertFalse($this->read($late)->onTime());
        $this->assertNull($this->settledOn($open));
        $this->assertFalse($this->read($open)->onTime());
    }

    public function test_two_payments_settle_on_the_day_of_the_last(): void
    {
        $invoice = $this->billed();
        $this->pay($invoice, '2026-11-14', 665_000);
        $this->assertNull($this->settledOn($invoice), 'partly paid is open');

        $this->pay($invoice, '2026-11-10');

        $this->assertSame('2026-11-14', $this->settledOn($invoice), 'the last by its own date, not by the day it was entered');
    }

    public function test_a_payment_dated_before_the_invoice_settles_it_on_the_invoice_date(): void
    {
        $invoice = $this->billed();
        $this->pay($invoice, '2026-10-10');

        $this->assertSame('2026-10-17', $this->settledOn($invoice), 'no invoice is settled before it exists');
    }

    public function test_a_giro_counts_the_day_it_clears_whatever_the_company_rule(): void
    {
        foreach ([false, true] as $rule) {
            app(Preferensi::class)->set(PreferensiKey::GiroSettlesWhenCleared, $rule);
            $told = $rule ? 'the rule on' : 'the rule off';
            [$onTime, $late, $waiting, $bounced] = [$this->billed(), $this->billed(), $this->billed(), $this->billed()];
            app(GiroService::class)->clear($this->payByGiro($onTime, '2026-11-01')->giro, '2026-11-16');
            app(GiroService::class)->clear($this->payByGiro($late, '2026-11-01')->giro, '2026-11-17');
            $this->payByGiro($waiting, '2026-11-01');
            app(GiroService::class)->bounce($this->payByGiro($bounced, '2026-11-01')->giro, '2026-11-10');

            $this->assertSame('2026-11-16', $this->settledOn($onTime), $told);
            $this->assertTrue($this->read($onTime)->onTime(), $told);
            $this->assertSame('2026-11-17', $this->settledOn($late), $told);
            $this->assertFalse($this->read($late)->onTime(), $told);
            $this->assertNull($this->settledOn($waiting), $told);
            $this->assertNull($this->settledOn($bounced), $told);
        }
    }

    public function test_a_return_counts_on_its_own_date_when_finance_credits_it_later(): void
    {
        $invoice = $this->billed();
        $this->pay($invoice, '2026-11-10', 1_332_000);
        $return = $this->giveBack($invoice, 2, '2026-11-12');
        $this->assertNull($this->settledOn($invoice), 'the credit waits until Finance gives it');

        $this->pay($invoice, '2026-12-05', credit: $return);

        $settled = $this->read($invoice);
        $this->assertSame('2026-11-12', $settled->settledOn?->toDateString());
        $this->assertTrue($settled->onTime());
        $this->assertSame(1_332_000, $settled->money);
        $this->assertSame(0, $settled->lowering, 'returned goods are not a discount');
    }

    public function test_a_return_pays_its_own_invoice_first_then_the_others(): void
    {
        $other = $this->billed(2);
        $own = $this->billed(2);
        $return = $this->giveBack($own, 1, '2026-10-20');
        $this->revise($this->pay($other, '2026-11-10'), fn (SalesReceipt $receipt) => $receipt->lines()->createMany([
            ['sort' => 1, 'receivable_type' => 'sales_invoice', 'receivable_id' => $own->id, 'amount' => (int) $own->total, 'discount' => 0],
            ['sort' => 2, 'receivable_type' => 'sales_return', 'receivable_id' => $return->id, 'amount' => -(int) $return->total, 'discount' => 0],
        ]));

        $this->assertSame(333_000, $this->read($other)->money);
        $this->assertSame(166_500, $this->read($own)->money, 'one of its two pieces came back');
    }

    public function test_credit_from_another_invoice_is_money(): void
    {
        $returned = $this->billed(2);
        $this->pay($returned, '2026-10-20');
        $return = $this->giveBack($returned, 2, '2026-10-25');
        $invoice = $this->billed(2);
        $this->pay($invoice, '2026-12-01', credit: $return);

        $settled = $this->read($invoice);
        $this->assertSame(333_000, $settled->money);
        $this->assertSame('2026-10-25', $settled->settledOn?->toDateString(), 'the shop had that money with us from the day of the return');
    }

    public function test_a_discount_and_a_write_off_lower_the_value(): void
    {
        $invoice = $this->billed();
        $this->pay($invoice, '2026-11-10', 1_648_350, 16_650);
        $settled = $this->read($invoice);
        $this->assertSame('2026-11-10', $settled->settledOn?->toDateString());
        $this->assertSame(1_648_350, $settled->money);
        $this->assertSame(16_650, $settled->lowering);

        $writtenOff = $this->billed();
        $this->pay($writtenOff, '2026-11-10', 0, 1_665_000);
        $this->assertSame(0, $this->read($writtenOff)->money);
        $this->assertSame(1_665_000, $this->read($writtenOff)->lowering);
    }

    public function test_a_paid_down_payment_counts_from_the_invoice_date(): void
    {
        $downPayment = $this->downPayment(333_000, '2026-10-05');
        $this->payDownPayment($downPayment, '2026-10-06', 333_000);
        $invoice = $this->billedLess($downPayment, 333_000);
        $this->assertNull($this->settledOn($invoice));

        $this->pay($invoice, '2026-10-17');

        $settled = $this->read($invoice);
        $this->assertSame('2026-10-17', $settled->settledOn?->toDateString());
        $this->assertSame(1_665_000, $settled->money);
    }

    public function test_an_unpaid_down_payment_settles_nothing(): void
    {
        $paidOnTime = $this->downPayment(333_000);
        $paidLate = $this->downPayment(333_000);
        $onTime = $this->billedLess($paidOnTime, 333_000);
        $late = $this->billedLess($paidLate, 333_000);
        $this->pay($onTime, '2026-11-01');
        $this->pay($late, '2026-11-01');
        $this->assertSame('paid', $onTime->fresh()->payment_status, 'the invoice itself owes nothing');
        $this->assertNull($this->settledOn($onTime), 'the shop still owes the down payment');

        $this->payDownPayment($paidOnTime, '2026-11-16', 333_000);
        $this->payDownPayment($paidLate, '2026-11-17', 333_000);

        $this->assertSame('2026-11-16', $this->settledOn($onTime));
        $this->assertTrue($this->read($onTime)->onTime());
        $this->assertSame('2026-11-17', $this->settledOn($late));
        $this->assertFalse($this->read($late)->onTime());
    }

    public function test_a_discount_on_the_down_payment_lowers_the_value_of_the_invoice_that_uses_it(): void
    {
        $downPayment = $this->downPayment(333_000);
        $this->payDownPayment($downPayment, '2026-10-17', 300_000, 33_000);
        $invoice = $this->billedLess($downPayment, 333_000);
        $this->pay($invoice, '2026-11-01');

        $this->assertSame(1_632_000, $this->read($invoice)->money);
        $this->assertSame(33_000, $this->read($invoice)->lowering);
    }

    public function test_moving_the_due_date_after_it_passed_changes_nothing(): void
    {
        $tooLate = $this->billed();
        $inTime = $this->billed();
        $this->moveDueDate($tooLate, '2026-11-30', '2026-11-20');
        $this->moveDueDate($inTime, '2026-11-30', '2026-11-10');

        $this->assertSame('2026-11-16', $this->read($tooLate)->dueOn->toDateString());
        $this->assertSame('2026-11-30', $this->read($inTime)->dueOn->toDateString());

        $this->moveDueDate($inTime, '2026-12-15', '2026-11-25');
        $this->moveDueDate($tooLate, '2026-12-15', '2026-11-25');
        $this->assertSame('2026-12-15', $this->read($inTime)->dueOn->toDateString(), 'moved again before the new date passed');
        $this->assertSame('2026-11-16', $this->read($tooLate)->dueOn->toDateString(), 'still too late');
    }

    public function test_a_due_date_before_the_invoice_itself_counts_as_the_invoice_date(): void
    {
        $delivery = $this->sentOut(10, '2026-10-16');
        $cash = $this->billedFrom($delivery, 4, '2026-10-17', null);
        $early = $this->billedFrom($delivery, 3, '2026-10-17', null);
        $late = $this->billedFrom($delivery, 3, '2026-10-17', null);
        $this->pay($cash, '2026-10-17');
        $this->pay($early, '2026-10-16');
        $this->pay($late, '2026-10-18');

        $this->assertSame('2026-10-16', $cash->due_date->toDateString(), 'no term: due the day the goods were delivered');
        $this->assertTrue($this->read($cash)->onTime());
        $this->assertTrue($this->read($early)->onTime());
        $this->assertFalse($this->read($late)->onTime());
    }

    public function test_a_due_date_typed_wrong_may_be_put_right_on_the_day_it_was_typed(): void
    {
        $sameDay = $this->billed(due: '2025-11-16');
        $nextDay = $this->billed(due: '2025-11-16');
        $moved = $this->billed();
        $this->moveDueDate($sameDay, '2026-11-16', '2026-10-17');
        $this->moveDueDate($nextDay, '2026-11-16', '2026-10-18');
        $this->moveDueDate($moved, '2025-11-30', '2026-11-10');
        $this->moveDueDate($moved, '2026-11-30', '2026-11-10');

        $this->assertSame('2026-11-16', $this->read($sameDay)->dueOn->toDateString());
        $this->assertSame('2026-10-17', $this->read($nextDay)->dueOn->toDateString(), 'a day later it had passed: the invoice date is left');
        $this->assertSame('2026-11-30', $this->read($moved)->dueOn->toDateString(), 'also when the wrong date came with a change');
    }

    public function test_a_return_from_a_delivery_belongs_to_the_invoices_of_that_delivery(): void
    {
        $delivery = $this->sentOut(6, '2026-10-17');
        $second = $this->billedFrom($delivery, 4, '2026-10-20');
        $first = $this->billedFrom($delivery, 2, '2026-10-18');
        $of = fn (?string $type, ?int $id): array => app(ReturnedGoods::class)->invoicesOf(new SalesReturn(['source_type' => $type, 'source_id' => $id]));

        $this->assertSame([$first->id, $second->id], $of('delivery', $delivery->id));
        $this->assertSame([$first->id], $of('sales_invoice', $first->id));
        $this->assertSame([], $of(null, null));
    }
}
