<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Client\Domain\Books\YearEnd;
use App\Client\Domain\Companies\Company;
use App\Client\Domain\Ops\Integrity\IntegrityFinding;
use App\Client\Domain\Ops\Integrity\LedgerIntegrity;
use App\Client\Domain\Points\InvoicePoints;
use App\Client\Domain\Points\PointCorrections;
use App\Client\Domain\Points\PointLedger;
use App\Client\Domain\Points\PointRow;
use App\Models\Sales\SalesInvoice;
use Carbon\CarbonImmutable;
use Tests\Feature\Client\Support\PointsFlow;
use Tests\TestCase;

/** The nightly check works the points of every invoice out again and names each one the ledger says something else about. */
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
}
