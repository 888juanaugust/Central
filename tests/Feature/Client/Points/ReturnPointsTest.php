<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Client\Domain\Claims\ReturnClaims;
use App\Client\Domain\Points\InvoicePoints;
use App\Client\Domain\Points\PointLedger;
use App\Client\Domain\Points\PointRow;
use App\Client\Domain\Stock\DamagedGoods;
use App\Client\Models\CustomerPointEntry;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesReturn;
use Carbon\CarbonImmutable;
use Tests\Feature\Client\Support\PointsFlow;
use Tests\TestCase;

/** Goods that come back in good condition take back the points they earned: an invoice of ten pieces that gave 15. */
final class ReturnPointsTest extends TestCase
{
    use PointsFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparePointsFlow();
        $this->pointsOn();
    }

    private function paid(int $qty = 10, string $on = '2026-11-10'): SalesInvoice
    {
        $invoice = $this->billed($qty);
        $this->pay($invoice, $on);

        return $invoice->fresh();
    }

    /** @return list<array{int, string, ?string}> points, date and document of what stands taken back */
    private function takenBack(): array
    {
        return app(PointLedger::class)->live()->where('kind', PointLedger::TAKEN_BACK)->orderBy('id')->get()
            ->map(fn (CustomerPointEntry $row): array => [$row->points, $row->entry_date->toDateString(), $row->source_number])->all();
    }

    public function test_good_goods_take_back_what_they_earned(): void
    {
        $invoice = $this->paid();
        $return = $this->giveBack($invoice, 2, '2026-11-20');

        $this->assertSame([[-3, '2026-11-20', $return->number]], $this->takenBack());
        $this->assertSame(12, $this->points());
        $this->assertSame(15, $this->points('2026-11-19'), 'still his the day before');
    }

    public function test_a_service_on_the_invoice_changes_nothing_for_the_goods_that_come_back(): void
    {
        $invoice = $this->billedWithService();
        $this->pay($invoice, '2026-11-10');

        $this->giveBack($invoice, 2, '2026-11-20');
        $this->assertSame(12, $this->points());

        $this->giveBack($invoice, 8, '2026-11-21');
        $this->assertSame(0, $this->points(), 'all the goods are back: nothing is left for the service');
    }

    public function test_a_return_before_the_payment_ends_the_same(): void
    {
        $invoice = $this->billed();
        $return = $this->giveBack($invoice, 2, '2026-10-25');
        $this->assertSame(0, $this->points(), 'nothing earned, nothing to take');

        $this->pay($invoice, '2026-11-10', 1_332_000);
        $this->pay($invoice, '2026-11-12', credit: $return);

        $this->assertSame(12, $this->points());
        $this->assertSame([[-3, '2026-11-10', $return->number]], $this->takenBack(), 'dated the day the points came');
    }

    public function test_damaged_goods_take_nothing_and_a_mixed_return_only_the_good(): void
    {
        $invoice = $this->paid();
        $line = $invoice->lines()->first()->id;
        $claims = app(ReturnClaims::class);

        $this->actingAs($this->sales);
        $damaged = $claims->file($invoice, $this->gudangJakarta, [['sales_invoice_line_id' => $line, 'quantity' => 1, 'condition' => DamagedGoods::DAMAGED]], 'Retak', $this->sales);
        $this->actingAs($this->inventory);
        $claims->verify($damaged, $this->inventory, '2026-11-20');
        $this->assertSame(15, $this->points());

        $this->actingAs($this->sales);
        $mixed = $claims->file($invoice, $this->gudangJakarta, [
            ['sales_invoice_line_id' => $line, 'quantity' => 3, 'condition' => DamagedGoods::DAMAGED],
            ['sales_invoice_line_id' => $line, 'quantity' => 2, 'condition' => DamagedGoods::GOOD],
        ], 'Salah kirim', $this->sales);
        $this->actingAs($this->inventory);
        $claims->verify($mixed, $this->inventory, '2026-11-20');

        $this->assertSame(12, $this->points());
    }

    public function test_the_percentage_is_the_owners(): void
    {
        $this->pointsOn(from: '2026-11-15', more: ['return_percent' => 150]);
        $this->pointsOn(from: '2026-11-25', more: ['return_percent' => 0]);
        $first = $this->paid();
        $second = $this->paid();
        $third = $this->paid();

        $this->giveBack($first, 2, '2026-11-14');
        $this->giveBack($second, 2, '2026-11-15');
        $this->giveBack($third, 2, '2026-11-25');

        $this->assertSame([-3, -4], array_column($this->takenBack(), 0), 'each by the setting of its own date');
    }

    public function test_single_pieces_returned_one_by_one_add_up(): void
    {
        $invoice = $this->paid();
        $this->giveBack($invoice, 1, '2026-11-20');
        $this->giveBack($invoice, 1, '2026-11-21');

        $this->assertSame([-1, -2], array_column($this->takenBack(), 0));
        $this->assertSame(12, $this->points());
    }

    public function test_a_return_entered_late_goes_before_those_dated_after_it(): void
    {
        $invoice = $this->paid();
        $later = $this->giveBack($invoice, 1, '2026-11-21');
        $earlier = $this->giveBack($invoice, 1, '2026-11-20');

        $this->assertEqualsCanonicalizing([[-1, '2026-11-20', $earlier->number], [-2, '2026-11-21', $later->number]], $this->takenBack());
    }

    public function test_everything_returned_leaves_nothing(): void
    {
        $this->giveBack($this->paid(), 10, '2026-11-20');
        $this->assertSame(0, $this->points());

        $rows = CustomerPointEntry::query()->count();
        $unpaid = $this->billed();
        $this->pay($unpaid, '2026-11-01', credit: $this->giveBack($unpaid, 10, '2026-10-20'));
        $this->assertSame('paid', $unpaid->fresh()->payment_status);
        $this->assertSame($rows, CustomerPointEntry::query()->count(), 'no money came: nothing earned, nothing taken');
    }

    public function test_a_return_from_a_delivery_reaches_its_invoice(): void
    {
        $delivery = $this->sentOut(10, '2026-10-17');
        $this->pay($this->billedFrom($delivery, 10, '2026-10-17'), '2026-11-10');
        $this->giveBack($delivery, 2, '2026-11-20');
        $this->assertSame(12, $this->points());

        $early = $this->sentOut(10, '2026-10-17');
        $this->giveBack($early, 2, '2026-10-20');
        $this->pay($this->billedFrom($early, 10, '2026-10-25'), '2026-11-10');
        $this->assertSame(24, $this->points(), 'the invoice came after the return');
    }

    public function test_a_return_from_a_delivery_fills_its_invoices_in_order(): void
    {
        $delivery = $this->sentOut(20, '2026-10-17');
        $second = $this->billedFrom($delivery, 10, '2026-10-20');
        $this->pay($second, '2026-11-10');
        $this->giveBack($delivery, 4, '2026-11-20');
        $this->assertSame(9, $this->points(), 'the only invoice of the delivery so far: six pieces of fifteen points');

        $first = $this->billedFrom($delivery, 10, '2026-10-18');
        $this->assertSame(15, $this->points(), 'an earlier invoice takes the return over, and earned nothing yet');
        $this->pay($first, '2026-11-12');
        $this->assertSame(24, $this->points());

        $this->giveBack($first, 8, '2026-11-15');
        $this->assertSame(30 - 15 - 3, $this->points(), 'eight of its pieces came back on the invoice itself: two of the four are left for the second');
    }

    public function test_a_return_without_a_document_changes_nothing(): void
    {
        $invoice = $this->paid();
        $return = $this->giveBack($invoice, 2, '2026-11-20');
        $this->revise($return, fn (SalesReturn $return) => $return->update(['return_type' => 'none', 'source_type' => null, 'source_id' => null]));

        $this->assertSame([], $this->takenBack());
        $this->assertSame(15, $this->points());
    }

    public function test_a_return_beyond_the_invoice_takes_back_no_more_than_it_gave(): void
    {
        $invoice = $this->paid();
        $return = $this->giveBack($invoice, 12, '2026-11-20');
        $stranger = $this->sampleItem(['number' => 'ITM-00002', 'name' => 'Gadget']);
        $this->revise($return, fn (SalesReturn $return) => $return->lines()->create(['sort' => 1, 'item_id' => $stranger->id, 'quantity' => 5, 'unit_id' => $stranger->unit1_id, 'base_quantity' => 5, 'unit_price' => 900_000, 'tax_code_id' => $this->vat->id, 'warehouse_id' => $this->gudangJakarta->id]));

        $this->assertSame([-15], array_column($this->takenBack(), 0));
        $this->assertSame(0, $this->points());
    }

    public function test_goods_are_valued_at_what_the_invoice_charged_for_them(): void
    {
        $invoice = $this->billed(5);
        $dear = $this->sampleItem(['number' => 'ITM-00002', 'name' => 'Gadget']);
        $this->stock($this->gudangJakarta, 10, $dear);
        $this->revise($invoice, fn (SalesInvoice $invoice) => $invoice->lines()->create(['sort' => 1, 'item_id' => $dear->id, 'quantity' => 1, 'unit_id' => $dear->unit1_id, 'base_quantity' => 1, 'unit_price' => 1_250_000, 'tax_code_id' => $this->vat->id, 'warehouse_id' => $this->gudangJakarta->id]));
        $this->pay($invoice, '2026-11-10');
        $this->assertSame(20, $this->points(), 'on 750.000 and 1.250.000');

        $this->revise($this->giveBack($invoice, 1, '2026-11-20'), fn (SalesReturn $return) => $return->lines()->first()->update(['item_id' => $dear->id, 'unit_price' => 1]));

        $this->assertSame([-12], array_column($this->takenBack(), 0), 'whatever price the return names: 12,5 of the 20, rounded down');
    }

    public function test_a_return_changed_moved_to_another_invoice_or_deleted_corrects_both(): void
    {
        $first = $this->paid();
        $second = $this->paid(5);
        $this->assertSame(22, $this->points());
        $return = $this->giveBack($first, 2, '2026-11-20');
        $this->assertSame(19, $this->points());

        $this->revise($return, fn (SalesReturn $return) => $return->lines()->first()->update(['quantity' => 4, 'base_quantity' => 4]));
        $this->assertSame(16, $this->points());

        $this->revise($return, fn (SalesReturn $return) => $return->update(['source_id' => $second->id]));
        $this->assertSame([[-5, '2026-11-20', $return->number]], $this->takenBack(), 'four of the five pieces that gave seven');
        $this->assertSame(17, $this->points());

        $this->docs->delete($return->fresh());
        $this->assertSame(22, $this->points());
    }

    public function test_points_already_spent_leave_a_balance_below_zero(): void
    {
        $invoice = $this->paid();
        $company = $this->openCompany('test');
        app(PointLedger::class)->write(new PointRow(customerId: $this->customer->id, companyId: $company->id, kind: PointLedger::USED, points: -15, on: CarbonImmutable::parse('2026-11-15'), lot: InvoicePoints::lot($company->id, $invoice->id)));

        $this->giveBack($invoice, 2, '2026-11-20');

        $this->assertSame(-3, $this->points());
    }
}
