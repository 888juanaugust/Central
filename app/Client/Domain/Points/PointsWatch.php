<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Client\Domain\Companies\CompanyContext;
use App\Client\Models\CustomerPointEntry;
use App\Client\Models\PointSettlement;
use App\Domain\Inventory\Costing\Recoster;
use App\Models\CashBank\Giro;
use App\Models\GeneralLedger\Posting;
use App\Models\Sales\SalesReturn;
use App\Models\Settlement\PaymentAllocation;
use Illuminate\Database\Query\Builder;

/**
 * Told of every posting, the new one and the one it replaces: works out again
 * the points of each invoice the document may have changed them for. Not of
 * the documents posted again for a new cost: a cost changes no points, and
 * their customers would all be held until the last one is posted.
 */
final class PointsWatch
{
    public function __construct(
        private readonly PointSettings $settings,
        private readonly InvoicePoints $points,
        private readonly ReturnedGoods $returned,
        private readonly CompanyContext $companies,
        private readonly Recoster $recoster,
    ) {}

    public function touched(Posting $posting): void
    {
        if ($this->recoster->isRunning() || $this->settings->startedOn() === null) {
            return;
        }
        $id = (int) $posting->document_id;
        $invoices = match ($posting->document_type) {
            'sales_invoice' => $this->returned->sharing($id),
            'sales_receipt' => $this->points->settledBy($this->allocations()->where('posting_id', $posting->id)),
            'sales_down_payment' => $this->points->deducting([$id]),
            'giro' => $this->ofGiro($id),
            'sales_return' => $this->ofReturn($id),
            'point_settlement' => PointSettlement::query()->whereKey($id)->where('source_type', 'sales_invoice')->pluck('source_id')->all(),
            default => [],
        };
        foreach (array_unique($invoices) as $invoiceId) {
            $this->points->refresh($invoiceId);
        }
    }

    /** @return list<int> what the receipt the giro came with settles */
    private function ofGiro(int $id): array
    {
        $giro = Giro::query()->where('source_type', 'sales_receipt')->find($id);

        return $giro === null ? [] : $this->points->settledBy($this->allocations()->where('payment_type', 'sales_receipt')->where('payment_id', $giro->source_id));
    }

    /** @return list<int> the invoices the return belongs to now, and those it took points from before */
    private function ofReturn(int $id): array
    {
        $return = SalesReturn::query()->find($id);
        $company = (int) $this->companies->current()?->id;
        $before = CustomerPointEntry::query()->where('company_id', $company)->where('source_type', 'sales_return')->where('source_id', $id)
            ->distinct()->pluck('lot')->map(InvoicePoints::invoiceOf(...))->filter()->values()->all();

        // Pieces of a delivery one invoice no longer takes go to the next.
        return array_merge(...array_map($this->returned->sharing(...), [...($return === null ? [] : $this->returned->invoicesOf($return)), ...$before]));
    }

    private function allocations(): Builder
    {
        return PaymentAllocation::query()->toBase();
    }
}
