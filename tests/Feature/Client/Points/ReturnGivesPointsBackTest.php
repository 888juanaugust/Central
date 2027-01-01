<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Client\Domain\Points\OrderPoints;
use App\Client\Domain\Points\PointLedger;
use App\Client\Domain\Points\PointSettlements;
use App\Client\Models\CustomerPointEntry;
use App\Client\Models\PointSettlement;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\CashBank\GiroService;
use App\Domain\Documents\PaymentMethod;
use App\Domain\Numbering\TransactionType;
use App\Domain\Posting\PeriodLock;
use App\Domain\Reports\Period;
use App\Domain\Reports\TradeReports;
use App\Domain\Sales\CommissionCalculator;
use App\Domain\Shared\Enums\ItemType;
use App\Models\Company\TransactionApprover;
use App\Models\GeneralLedger\JournalLine;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use App\Models\Sales\SalesReceipt;
use App\Models\Sales\SalesReturn;
use Tests\Feature\Client\Support\PointsFlow;
use Tests\TestCase;

/** Goods that points paid for give the points back in proportion when they return; only the rest of the return is credit in rupiah. */
final class ReturnGivesPointsBackTest extends TestCase
{
    use PointsFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparePointsFlow();
        $this->pointsOn();
    }

    private function orderWith(int $points): SalesOrder
    {
        $this->given($points);
        $order = $this->order(10, $this->gudangJakarta);
        $this->putOn($order, $points);

        return $this->accepted($order);
    }

    /** An invoice of ten pieces, 1.665.000, of which so many points paid their part. */
    private function paidWith(int $points = 340): SalesInvoice
    {
        return $this->invoicedFrom($this->orderWith($points), 10, '2026-10-20');
    }

    /** @return array{0: int, 1: int, 2: int} what the shop has, what the return gave back, and its credit in rupiah */
    private function stand(SalesReturn $return): array
    {
        $given = (int) app(PointLedger::class)->live()->where('kind', PointLedger::GIVEN_BACK)->where('source_type', 'sales_return')->where('source_id', $return->id)->sum('points');
        $this->assertSame($given, (int) app(PointSettlements::class)->of($return)?->lines()->sum('points'), 'the ledger and the settlement say the same');

        return [$this->points('2026-10-31'), $given, -$return->fresh()->balance()];
    }

    /** What the discount account holds. */
    private function discounted(): int
    {
        return (int) JournalLine::query()->whereHas('posting', fn ($query) => $query->whereNull('superseded_at'))
            ->whereHas('account', fn ($query) => $query->where('no', '4310'))->selectRaw('coalesce(sum(debit - credit), 0) as amount')->value('amount');
    }

    private function resize(SalesInvoice|SalesReturn $document, int $qty): void
    {
        $this->revise($document, fn (SalesInvoice|SalesReturn $document) => $document->lines()->first()->update(['quantity' => $qty, 'base_quantity' => $qty]));
    }

    public function test_all_goods_returned_give_all_points_back(): void
    {
        $invoice = $this->paidWith();
        $this->assertSame(340_000, $this->discounted());
        $return = $this->giveBack($invoice, 10, '2026-10-25');

        $this->assertSame([340, 340, 1_325_000], $this->stand($return));
        $this->assertSame(0, $this->discounted());
        $entry = CustomerPointEntry::query()->where('kind', PointLedger::GIVEN_BACK)->sole();
        $this->assertSame(['returned', $return->number, 1_000], [$entry->reason, $entry->source_number, $entry->rate]);
        $this->assertSame([340_000, 1_325_000], [$invoice->fresh()->paid_amount, $invoice->fresh()->balance()], 'the credit pays the rest of the invoice');
    }

    public function test_part_of_the_goods_gives_its_share(): void
    {
        $return = $this->giveBack($this->paidWith(), 2, '2026-10-25');

        $this->assertSame([68, 68, 265_000], $this->stand($return));
        $this->assertSame(272_000, $this->discounted());
    }

    public function test_the_customer_statement_shows_the_points_given_back(): void
    {
        $return = $this->giveBack($this->paidWith(), 2, '2026-10-25');

        $rows = collect(TradeReports::statement('customer', $this->customer->id, Period::month(2026, 10)));
        $given = $rows->first(fn (array $row): bool => $row['kind'] === __('Points') && $row['number'] === $return->number);
        $this->assertSame([68_000, null], [$given['charge'] ?? null, $given['payment'] ?? null]);
        $this->assertSame(1_325_000 - 265_000, $rows->last()['balance']);
    }

    public function test_single_pieces_add_up_and_never_give_money_for_points(): void
    {
        $invoice = $this->paidWith(333);
        $given = [];
        for ($piece = 1; $piece <= 10; $piece++) {
            $given[] = $this->stand($this->giveBack($invoice, 1, '2026-10-25'))[1];
        }

        $this->assertSame([34, 33], array_slice($given, 0, 2));
        $this->assertSame([333, 333], [array_sum($given), $this->points('2026-10-31')]);
        $this->assertSame(0, $this->discounted());
    }

    public function test_damaged_goods_give_the_points_back_too(): void
    {
        $invoice = $this->paidWith();
        $this->pay($invoice, '2026-10-22');
        $earned = $this->points('2026-10-31');
        $this->assertSame(11, $earned);

        $return = $this->giveBack($invoice, 2, '2026-10-25', damaged: true);
        $this->assertSame([$earned + 68, 68, 265_000], $this->stand($return), 'and take none of the earned ones');
    }

    public function test_a_service_that_comes_back_gives_its_share_too(): void
    {
        $service = $this->sampleItem(['number' => 'SVC-1', 'name' => 'Ongkos kirim', 'item_type' => ItemType::Service]);
        $invoice = $this->paidWith();
        $this->revise($invoice, fn (SalesInvoice $invoice) => $invoice->lines()->create(['sort' => 1, 'item_id' => $service->id, 'quantity' => 1, 'unit_id' => $service->unit1_id, 'base_quantity' => 1, 'unit_price' => 1_500_000, 'tax_code_id' => $this->vat->id]));
        $return = SalesReturn::query()->create(['number' => 'SR-S', 'trans_date' => '2026-10-25', 'customer_id' => $invoice->customer_id, 'branch_id' => $invoice->branch_id, 'return_type' => 'invoice', 'source_type' => 'sales_invoice', 'source_id' => $invoice->id, 'taxable' => true, 'inclusive_tax' => false, 'created_by' => $this->owner->id]);
        $return->lines()->create(['sort' => 0, 'item_id' => $service->id, 'quantity' => 1, 'unit_id' => $service->unit1_id, 'base_quantity' => 1, 'unit_price' => 1_500_000, 'tax_code_id' => $this->vat->id]);
        $return->refreshTotal();
        $this->docs->created($return);

        $this->assertSame([170, 170, 1_495_000], $this->stand($return->fresh()));
    }

    public function test_an_order_paid_whole_with_points_gives_no_credit_in_rupiah(): void
    {
        $return = $this->giveBack($this->paidWith(1_665), 4, '2026-10-25');

        $this->assertSame([666, 666, 0], $this->stand($return));
        $this->assertSame('paid', $return->fresh()->payment_status);
    }

    public function test_a_return_from_a_delivery_over_two_invoices(): void
    {
        $delivery = $this->deliver($this->orderWith(800), 10);
        $first = $this->billedFrom($delivery, 4, '2026-10-20');
        $next = $this->billedFrom($delivery, 6, '2026-10-21');
        $this->assertSame([666_000, 134_000], [$first->paid_amount, $next->paid_amount]);

        $return = $this->giveBack($delivery, 7, '2026-10-25');
        // All four pieces of the first, paid whole with points; three of the six of the next, which paid 134 of 999.
        $this->assertSame([666 + 67, 666 + 67, 1_165_500 - 733_000], $this->stand($return));
        $this->assertSame([[$first->id, 666], [$next->id, 67]], app(PointSettlements::class)->of($return)?->lines()->get()->map(fn ($line): array => [$line->sales_invoice_id, $line->points])->all());
    }

    public function test_goods_returned_before_their_invoice_give_the_points_back_once_it_is_made(): void
    {
        $delivery = $this->deliver($this->orderWith(340), 10);
        $return = $this->giveBack($delivery, 2, '2026-10-19');
        $this->assertSame([0, 0, 333_000], $this->stand($return));

        $this->billedFrom($delivery, 10, '2026-10-20');
        $this->assertSame([68, 68, 265_000], $this->stand($return));
        $this->assertSame('2026-10-20', app(PointSettlements::class)->of($return)?->trans_date->toDateString(), 'not before the points paid');
    }

    public function test_a_return_changed_or_deleted_takes_the_points_again(): void
    {
        $invoice = $this->paidWith();
        $return = $this->giveBack($invoice, 2, '2026-10-25');
        $this->resize($return, 5);
        $this->assertSame([170, 170, 662_500], $this->stand($return));

        $this->putOn($this->order(10, $this->gudangJakarta), 170);
        $this->docs->delete($return->fresh());
        $this->assertSame([-170, null], [$this->points('2026-10-31'), app(PointSettlements::class)->of($return)], 'already used: the balance is below zero until more is earned');
        $this->assertSame(340_000, $this->discounted());
    }

    public function test_a_return_saved_again_changes_nothing(): void
    {
        $invoice = $this->paidWith(333);
        [$first, $next] = [$this->giveBack($invoice, 1, '2026-10-25'), $this->giveBack($invoice, 1, '2026-10-24')];
        $rows = CustomerPointEntry::query()->count();
        $this->resize($next, 1);
        $this->resize($first, 1);

        $this->assertSame($rows, CustomerPointEntry::query()->count());
        $this->assertSame([34, 33], [$this->stand($first)[1], $this->stand($next)[1]]);
    }

    public function test_a_return_that_waits_for_approval_gives_nothing_yet(): void
    {
        $rule = TransactionApprover::query()->create(['transaction_type' => TransactionType::SalesReturn->value, 'rule' => TransactionApprover::ANY_ONE, 'min_amount' => 0, 'is_active' => true]);
        $rule->approvers()->attach($this->marketing);
        $return = $this->giveBack($this->paidWith(), 2, '2026-10-25');
        $this->assertSame([0, 0, 333_000], $this->stand($return));

        app(ApprovalEngine::class)->approve($return, $this->marketing);
        $this->assertSame([68, 68, 265_000], $this->stand($return));
    }

    public function test_points_back_last_at_least_thirty_days(): void
    {
        $this->given(340, '2025-10-25', 12); // they end on 25 October 2026
        $order = $this->order(10, $this->gudangJakarta);
        $this->putOn($order, 340);
        $invoice = $this->invoicedFrom($this->accepted($order), 10, '2026-10-20');
        $this->onDay('2026-10-28', fn () => $this->giveBack($invoice, 10, '2026-10-28'));

        $this->assertSame([340, 340, 0], [$this->points('2026-10-28'), $this->points('2026-11-26'), $this->points('2026-11-28')]);
    }

    public function test_credit_already_used_leaves_no_points_to_give_back(): void
    {
        $delivery = $this->deliver($this->orderWith(340), 10);
        $return = $this->giveBack($delivery, 2, '2026-10-19');
        $this->pay($this->billed(), '2026-10-19', credit: $return);
        $this->assertSame(0, $return->fresh()->balance());

        $invoice = $this->billedFrom($delivery, 10, '2026-10-20');
        $this->assertSame([340_000, 1_325_000], [$invoice->paid_amount, $invoice->balance()]);
        $this->assertSame([15, 0, 0], $this->stand($return), '15 earned by the invoice the credit paid');
        $this->assertSame([15 + 34, 34, 132_500], $this->stand($this->giveBack($delivery, 1, '2026-10-26')), 'a later return gives its own share only');
    }

    public function test_an_invoice_changed_or_deleted_after_a_return(): void
    {
        $order = $this->orderWith(1_665);
        $invoice = $this->invoicedFrom($order, 10, '2026-10-20');
        $return = $this->giveBack($invoice, 2, '2026-10-25');
        $this->assertSame([333, 333, 0], $this->stand($return));

        $this->resize($invoice, 8); // 1.332.000: every point of it still pays, and the two pieces are a quarter
        $this->assertSame([333, 333, 0], $this->stand($return));
        $this->assertSame(1_332, app(OrderPoints::class)->of($order)->taken);

        $this->docs->delete($invoice->fresh());
        $this->assertSame([0, 0, 333_000], $this->stand($return), 'no invoice, so nothing the points paid came back');
        $this->assertSame([1_665, 0], [app(OrderPoints::class)->of($order)->points, app(OrderPoints::class)->of($order)->taken]);
        $this->assertSame(0, PointSettlement::query()->count());
    }

    public function test_a_closed_month_keeps_what_a_return_gave_back(): void
    {
        $invoice = $this->paidWith(333);
        $november = $this->onDay('2026-11-03', fn (): SalesReturn => $this->giveBack($invoice, 1, '2026-11-03'));
        $october = $this->onDay('2026-11-04', fn (): SalesReturn => $this->giveBack($invoice, 1, '2026-10-31'));
        $this->assertSame([34, 33], [$this->stand($november)[1], $this->stand($october)[1]]);

        $this->onDay('2026-11-05', function () use ($november): void {
            app(PeriodLock::class)->close(2026, 10);
            $this->docs->delete($november->fresh());
        });
        $this->assertSame(33, $this->stand($october)[1], 'worked out again it would be 34, in a month that is closed');
    }

    public function test_the_commission_falls_as_for_a_return_in_money(): void
    {
        [$ana, $ben] = [$this->sampleEmployee(['name' => 'Ana']), $this->sampleEmployee(['number' => 'EMP-00002', 'name' => 'Ben'])];
        foreach ([[$ana, true], [$ben, false]] as [$salesperson, $points]) {
            $invoice = $points ? $this->paidWith() : $this->invoicedFrom($this->accepted($this->order(10, $this->gudangJakarta)), 10, '2026-10-20');
            $return = $this->giveBack($invoice, 2, '2026-10-25');
            foreach ([$invoice, $return] as $document) {
                $document->lines()->update(['salesman_id' => $salesperson->id]);
            }
            $receipt = $this->pay($invoice, '2026-10-30', credit: $return);
            $this->assertSame($points ? 1_060_000 : 1_332_000, (int) $receipt->amount);
        }

        $rows = collect(app(CommissionCalculator::class)->statement('2026-10-01', '2026-10-31', 'payment'))->keyBy('name');
        $this->assertSame([1_200_000, '8.0000'], [$rows['Ben']['sales'], $rows['Ben']['quantity']]);
        $this->assertSame([1_200_000, '8.0000'], [$rows['Ana']['sales'], $rows['Ana']['quantity']]);
    }

    public function test_two_returns_before_their_invoice_keep_what_each_gave_when_it_is_saved_again(): void
    {
        $delivery = $this->deliver($this->orderWith(333), 10);
        $later = $this->giveBack($delivery, 1, '2026-10-19');
        $earlier = $this->giveBack($delivery, 1, '2026-10-18');
        $invoice = $this->billedFrom($delivery, 10, '2026-10-20');
        $this->assertSame([34, 33], [$this->stand($earlier)[1], $this->stand($later)[1]]);

        $this->revise($invoice, fn (SalesInvoice $invoice) => $invoice->update(['description' => 'Disimpan lagi']));
        $this->assertSame([34, 33], [$this->stand($earlier)[1], $this->stand($later)[1]]);
    }

    /** Goods returned before their invoice, their credit used on another invoice by a receipt, then invoiced and paid with 1.000 points. */
    private function creditUsedFirst(array $receipt = []): array
    {
        $delivery = $this->deliver($this->orderWith(1_000), 10);
        $return = $this->giveBack($delivery, 10, '2026-10-19');
        $paid = $this->pay($this->billed(20), '2026-10-19', credit: $return, header: $receipt);
        $invoice = $this->billedFrom($delivery, 10, '2026-10-20');
        $this->assertSame([1_000_000, 0, 0], [$invoice->paid_amount, $this->stand($return)[1], $return->fresh()->balance()]);

        return [$return, $paid];
    }

    public function test_credit_that_comes_free_again_is_points_as_far_as_points_paid(): void
    {
        [$return, $receipt] = $this->creditUsedFirst();
        $this->revise($receipt, fn (SalesReceipt $receipt) => $receipt->update(['description' => 'Disimpan lagi']));
        $this->assertSame([0, 0], array_slice($this->stand($return), 1), 'the receipt still uses all of it');

        $this->docs->delete($receipt->fresh());
        $this->assertSame([1_000, 1_000, 665_000], $this->stand($return));
    }

    public function test_credit_used_by_a_giro_that_bounces_is_points_as_far_as_points_paid(): void
    {
        [$return, $receipt] = $this->creditUsedFirst(['payment_method' => PaymentMethod::Cheque, 'cheque_no' => 'GR-1', 'cheque_date' => '2026-10-19']);
        app(GiroService::class)->bounce($receipt->giro()->sole(), '2026-10-21');

        $this->assertSame([1_000, 1_000, 665_000], $this->stand($return));
    }
}
