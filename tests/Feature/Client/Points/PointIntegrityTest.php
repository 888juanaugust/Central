<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Client\Domain\Books\YearEnd;
use App\Client\Domain\Companies\Company;
use App\Client\Domain\Ops\Integrity\IntegrityFinding;
use App\Client\Domain\Ops\Integrity\LedgerIntegrity;
use App\Client\Domain\Orders\OrderSplitter;
use App\Client\Domain\Points\InvoicePoints;
use App\Client\Domain\Points\OrderPoints;
use App\Client\Domain\Points\PointCorrections;
use App\Client\Domain\Points\PointLedger;
use App\Client\Domain\Points\PointRow;
use App\Client\Domain\Points\PointSettlements;
use App\Client\Domain\Points\SpentPoints;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Posting\PostingService;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use App\Models\Sales\SalesReturn;
use Carbon\CarbonImmutable;
use Tests\Feature\Client\Support\PointsFlow;
use Tests\TestCase;

/** The nightly check works the points of every invoice, order and return out again and names each one the ledger says something else about. */
final class PointIntegrityTest extends TestCase
{
    use PointsFlow;

    private SalesInvoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparePointsFlow();
        $this->pointsOn();
        $this->invoice = $this->billed();
        $this->pay($this->invoice, '2026-10-17');
    }

    private function stray(int $points, Company $company, int $invoiceId, string $number, string $kind = PointLedger::EARNED): void
    {
        app(PointLedger::class)->write(new PointRow(customerId: $this->customer->id, companyId: $company->id, kind: $kind, points: $points, on: CarbonImmutable::parse('2026-10-17'),
            lot: InvoicePoints::lot($company->id, $invoiceId), expiresOn: $points > 0 ? CarbonImmutable::parse('2027-10-17') : null, sourceType: 'sales_invoice', sourceId: $invoiceId, sourceNumber: $number));
    }

    /** An accepted order of so many pieces with so many points on it. */
    private function orderWith(int $points, int $qty = 10): SalesOrder
    {
        $this->given($points);
        $order = $this->order($qty, $this->gudangJakarta);
        $this->putOn($order, $points);

        return $this->accepted($order);
    }

    /** @return list<string> */
    private function found(): array
    {
        return array_map(fn (IntegrityFinding $finding): string => $finding->line(), app(LedgerIntegrity::class)->findings());
    }

    public function test_points_that_match_their_documents_are_clean(): void
    {
        $this->giveBack($this->invoice, 2, '2026-10-20');
        $this->billed();
        $this->stray(-4, Company::bySlug('test'), $this->invoice->id, 'SO-1', PointLedger::USED);
        app(PointCorrections::class)->make($this->customer, 50, 'Hadiah ulang tahun', $this->owner);

        $this->assertSame([], $this->found());
    }

    public function test_points_no_document_explains_are_named(): void
    {
        $this->stray(5, Company::bySlug('test'), $this->invoice->id, $this->invoice->number);

        $this->assertSame(["[points] {$this->invoice->number}: ledger 20, documents 15"], $this->found());
    }

    public function test_points_a_document_should_have_given_are_named(): void
    {
        $row = app(PointLedger::class)->live()->sole();
        app(PointLedger::class)->reverse($row);

        $this->assertSame(["[points] {$this->invoice->number}: ledger 0, documents 15"], $this->found());
    }

    public function test_points_of_an_invoice_that_is_gone_are_named(): void
    {
        $this->stray(7, Company::bySlug('test'), 999_999, 'INV-GONE');

        $this->assertSame(['[points] INV-GONE: ledger 7, documents 0'], $this->found());
    }

    public function test_another_company_s_points_are_left_to_its_own_sweep(): void
    {
        $this->stray(9, Company::bySlug('other'), $this->invoice->id, 'INV-OTHER');
        $this->assertSame([], $this->found());

        $this->openCompany('other');
        $this->assertSame(['[points] INV-OTHER: ledger 9, documents 0'], $this->found());
    }

    public function test_points_do_not_hold_up_the_closing_of_the_year(): void
    {
        $this->stray(5, Company::bySlug('test'), $this->invoice->id, $this->invoice->number);

        $this->assertNotSame([], $this->found());
        $this->assertSame([], app(LedgerIntegrity::class)->books());
        $check = collect(app(YearEnd::class)->checklist(YearEnd::startOf('2026-10-17')))->firstWhere('key', 'integrity');
        $this->assertTrue($check->passed, 'points are not in the books');
    }

    public function test_orders_invoices_and_returns_that_agree_are_clean(): void
    {
        $this->stock($this->gudangSurabaya, 100, date: '2026-10-01');
        $this->given(200);
        $scattered = $this->order(195, $this->gudangJakarta);
        $this->putOn($scattered, 200);
        $pieces = app(OrderSplitter::class)->execute($scattered->fresh(), app(OrderSplitter::class)->plan($scattered->fresh()), $this->marketing);
        $this->assertCount(2, array_filter($pieces, fn (SalesOrder $piece): bool => app(OrderPoints::class)->of($piece)->points > 0));

        $this->stock($this->gudangJakarta, 100, date: '2026-10-01');
        $order = $this->orderWith(1_000);
        $first = $this->invoicedFrom($order, 4, '2026-10-20');
        $this->invoicedFrom($order, 6, '2026-10-21');
        $this->giveBack($first, 1, '2026-10-22');
        $this->given(300);
        $this->putOn($this->order(10, $this->gudangJakarta), 300);

        $this->assertSame([], $this->found());
    }

    public function test_an_invoice_that_waits_for_the_owner_is_clean(): void
    {
        $order = $this->orderWith(340);
        $this->actingAs($this->finance);
        $invoice = $this->invoicedFrom($order, 10, '2026-10-20', by: $this->finance);
        $this->revise($invoice, fn (SalesInvoice $invoice) => $invoice->lines()->first()->update(['quantity' => 9, 'base_quantity' => 9]));
        $this->actingAs($this->owner);

        $this->assertFalse(app(ApprovalEngine::class)->isApproved($invoice->fresh()));
        $this->assertSame([], $this->found());
    }

    public function test_points_left_on_a_rejected_or_deleted_order_are_named(): void
    {
        $this->given(100);
        $rejected = $this->order(10, $this->gudangJakarta);
        app(ApprovalEngine::class)->reject($rejected, $this->marketing, 'Not now');
        $deleted = $this->order(10, $this->gudangJakarta);
        $this->docs->delete($deleted->fresh());
        $this->assertSame([], $this->found());

        app(SpentPoints::class)->use($rejected, 10, 1_000);
        app(SpentPoints::class)->use($deleted, 20, 1_000);

        $this->assertSame(["[points] {$rejected->number}: ledger 10, documents 0", "[points] {$deleted->number}: ledger 20, documents 0"], $this->found());
    }

    public function test_an_order_whose_invoices_took_more_than_its_points_is_named(): void
    {
        $order = $this->orderWith(340);
        $this->invoicedFrom($order, 10, '2026-10-20');
        app(SpentPoints::class)->giveBack($order, 100, $order, SpentPoints::CHANGED);
        $this->assertSame(["[points] {$order->number}: ledger 240, documents 340"], $this->found());

        app(SpentPoints::class)->giveBack($order, 240, $order, SpentPoints::CHANGED);
        $this->assertSame(["[points] {$order->number}: ledger 0, documents 340"], $this->found());
    }

    public function test_points_left_on_an_order_invoiced_whole_are_named(): void
    {
        $order = $this->orderWith(340);
        $invoice = $this->invoicedFrom($order, 10, '2026-10-20');
        $this->given(50);
        app(SpentPoints::class)->use($order, 50, 1_000);

        $this->assertSame(["[points] {$order->number}: ledger 390, documents 340"], $this->found());

        $this->revise($invoice, fn (SalesInvoice $invoice) => $invoice->update(['description' => 'Disimpan lagi']));
        $this->assertSame([], $this->found(), 'saving the invoice again puts it right');
    }

    public function test_more_points_than_the_order_costs_are_named(): void
    {
        $order = $this->orderWith(340);
        $this->given(2_000);
        app(SpentPoints::class)->use($order, 2_000, 1_000);

        $this->assertSame(["[points] {$order->number}: ledger 2340, documents 1665"], $this->found());
    }

    public function test_an_approved_invoice_whose_points_do_not_pay_it_is_named(): void
    {
        $invoice = $this->invoicedFrom($this->orderWith(340), 10, '2026-10-20');
        app(PostingService::class)->unpost(app(PointSettlements::class)->of($invoice));

        $this->assertSame(["[points] {$invoice->number}: ledger 0, documents 340"], $this->found());
    }

    public function test_a_return_whose_points_differ_from_its_settlement_is_named(): void
    {
        $order = $this->orderWith(340);
        $return = $this->giveBack($this->invoicedFrom($order, 10, '2026-10-20'), 2, '2026-10-22');
        $this->assertSame([], $this->found());
        app(SpentPoints::class)->giveBack($order, 5, $return, SpentPoints::RETURNED);
        $this->assertSame(["[points] {$return->number}: ledger 73, documents 68"], $this->found());

        app(SpentPoints::class)->returnedBy([$return->id])->get()->each(app(PointLedger::class)->reverse(...));
        $this->assertSame(["[points] {$return->number}: ledger 0, documents 68"], $this->found());
    }

    public function test_points_of_a_return_that_is_gone_are_named(): void
    {
        $order = $this->orderWith(340);
        $return = $this->giveBack($this->invoicedFrom($order, 10, '2026-10-20'), 2, '2026-10-22');
        $this->docs->delete($return->fresh());
        $this->assertSame([], $this->found());
        app(SpentPoints::class)->giveBack($order, 5, $return, SpentPoints::RETURNED);

        $this->assertSame(["[points] {$return->number}: ledger 5, documents 0"], $this->found());
    }

    public function test_another_company_s_orders_are_left_to_its_own_sweep(): void
    {
        app(PointLedger::class)->write(new PointRow(customerId: $this->customer->id, companyId: Company::bySlug('other')->id, kind: PointLedger::USED, points: -9, on: CarbonImmutable::parse('2026-10-17'),
            lot: 'correction:1', sourceType: 'sales_order', sourceId: 999_999, sourceNumber: 'SO-OTHER', rate: 1_000));
        $this->assertSame([], $this->found());

        $this->openCompany('other');
        $this->assertSame(['[points] SO-OTHER: ledger 9, documents 0'], $this->found());
    }

    public function test_a_return_that_gave_no_points_back_for_its_goods_is_named(): void
    {
        $return = $this->giveBack($this->invoicedFrom($this->orderWith(340), 10, '2026-10-20'), 2, '2026-10-22');
        $settlement = app(PointSettlements::class)->of($return);
        app(PostingService::class)->unpost($settlement);
        $settlement->delete();
        app(SpentPoints::class)->returnedBy([$return->id])->get()->each(app(PointLedger::class)->reverse(...));
        $this->assertSame(["[points] {$return->number}: ledger 0, documents 68"], $this->found());

        $this->revise($return, fn (SalesReturn $return) => $return->update(['description' => 'Disimpan lagi']));
        $this->assertSame([], $this->found(), 'saving the return again puts it right');
    }
}
