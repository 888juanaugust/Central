<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Domain\Approval\ApprovalEngine;
use App\Models\Sales\SalesInvoice;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Client\Support\PointsFlow;
use Tests\TestCase;

/** Two people who work on one customer's documents at once wait for each other: every change holds the documents, then the orders, and the customer's points last. */
final class PointLocksTest extends TestCase
{
    use PointsFlow;

    /** @var list<string> */
    private array $held = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->preparePointsFlow();
        $this->pointsOn();
        DB::listen(function (QueryExecuted $query): void {
            if (str_contains($query->sql, 'pg_advisory_xact_lock') && str_starts_with((string) ($query->bindings[0] ?? ''), 'customer-points:')) {
                $this->held[] = 'points';
            } elseif (preg_match('/from "(sales_invoices|sales_returns|sales_orders)".* for update/s', $query->sql, $found) === 1) {
                $this->held[] = $found[1];
            }
        });
    }

    /** @param  list<string>  $also  what the change holds besides, before the points */
    private function assertPointsLast(array $also, Closure $change, string $what): mixed
    {
        $this->held = [];
        $done = $change();
        $first = array_values(array_unique($this->held));
        $this->assertSame([], array_diff([...$also, 'points'], $first), $what);
        $this->assertSame('points', end($first), $what.': '.implode(', ', $first));

        return $done;
    }

    public function test_the_points_are_held_last(): void
    {
        $this->given(440);
        $order = $this->order(10, $this->gudangJakarta);
        $this->assertPointsLast(['sales_orders'], fn () => $this->putOn($order, 340), 'points typed on an order');
        $this->accepted($order);

        $this->actingAs($this->finance);
        $invoice = $this->assertPointsLast(['sales_invoices', 'sales_orders'], fn (): SalesInvoice => $this->invoicedFrom($order, 10, '2026-10-20', by: $this->finance), 'an invoice made');
        $this->assertPointsLast(['sales_invoices', 'sales_orders'], fn () => $this->revise($invoice, fn (SalesInvoice $invoice) => $invoice->lines()->first()->update(['quantity' => 9, 'base_quantity' => 9])), 'an invoice changed');
        $this->actingAs($this->owner);
        $this->assertPointsLast(['sales_invoices', 'sales_orders'], fn () => app(ApprovalEngine::class)->approve($invoice->fresh(), $this->owner), 'an invoice approved');

        $return = $this->assertPointsLast(['sales_invoices', 'sales_returns', 'sales_orders'], fn () => $this->giveBack($invoice->fresh(), 2, '2026-10-21'), 'goods returned');
        $this->assertPointsLast(['sales_invoices'], fn () => $this->pay($invoice, '2026-10-21', 100_000), 'money received');
        $receipt = $this->assertPointsLast(['sales_invoices', 'sales_returns', 'sales_orders'], fn () => $this->pay($this->billed(), '2026-10-21', credit: $return), 'a credit used');
        $this->assertPointsLast(['sales_invoices', 'sales_returns', 'sales_orders'], fn () => $this->docs->delete($receipt->fresh()), 'a receipt deleted');
        $this->assertPointsLast(['sales_invoices', 'sales_returns', 'sales_orders'], fn () => $this->docs->delete($return->fresh()), 'a return deleted');
    }
}
