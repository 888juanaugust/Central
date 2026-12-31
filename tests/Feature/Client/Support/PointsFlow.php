<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Support;

use App\Client\Domain\Companies\CompanyContext;
use App\Client\Domain\Points\OrderPoints;
use App\Client\Domain\Points\PointLedger;
use App\Client\Domain\Points\PointRow;
use App\Client\Domain\Points\PointSettings;
use App\Client\Domain\Points\PointsOnOrder;
use App\Client\Domain\Points\PointWallet;
use App\Client\Domain\Stock\DamagedGoods;
use App\Client\Seeders\ScrapWarehouseSeeder;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Documents\PaymentMethod;
use App\Domain\Shared\Enums\AccountType;
use App\Domain\Shared\Enums\ItemType;
use App\Models\GeneralLedger\Account;
use App\Models\GeneralLedger\DocumentRevision;
use App\Models\Sales\Delivery;
use App\Models\Sales\SalesDownPayment;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use App\Models\Sales\SalesReceipt;
use App\Models\Sales\SalesReturn;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * What the points tests do in the company of OrderFlow: switch points on,
 * bill the customer with a due date, pay in money, by giro or with the credit
 * of a return, and take goods back.
 */
trait PointsFlow
{
    use OrderFlow;

    protected function preparePointsFlow(): void
    {
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 200, date: '2026-10-01');
        (new ScrapWarehouseSeeder)->run(); // the fixture's branches came after the seed
        // The database stamps a revision with its own clock; here it follows the test's.
        DocumentRevision::creating(function (DocumentRevision $revision): void {
            $revision->created_at = now();
        });
    }

    /** Runs something on another day, then returns to today. */
    protected function onDay(string $day, Closure $do): mixed
    {
        $today = CarbonImmutable::now();
        $this->clock($day.' 10:00:00');
        try {
            return $do();
        } finally {
            $this->clock($today->toDateTimeString());
        }
    }

    /** Points switched on, or their settings changed, from a date. */
    protected function pointsOn(int $rate = 100_000, int $value = 1_000, string $from = '2026-10-01', array $more = []): void
    {
        $this->onDay($from, fn () => app(PointSettings::class)->save($more + ['starts_on' => $from, 'enabled' => true, 'purchase_per_point' => $rate, 'value_per_point' => $value, 'return_percent' => 100, 'months' => 12], $this->owner));
    }

    /** Points the shop holds from a day on, as the Owner's correction gives them, for so many months. */
    protected function given(int $points, string $on = '2026-10-01', int $months = 12): void
    {
        $day = CarbonImmutable::parse($on);
        app(PointLedger::class)->write(new PointRow(customerId: $this->customer->id, companyId: (int) app(CompanyContext::class)->current()?->id, kind: PointLedger::CORRECTED, points: $points,
            on: $day, lot: 'correction:'.Str::uuid(), expiresOn: $day->addMonthsNoOverflow($months), reason: 'Hadiah pembukaan'), $this->owner);
    }

    /** So many points on an order, typed by the salesperson who entered it (or someone else). */
    protected function putOn(SalesOrder $order, int $points, ?User $by = null): PointsOnOrder
    {
        $signedIn = auth()->user();
        $by ??= $this->sales;
        $this->actingAs($by);
        try {
            return app(OrderPoints::class)->set($order->fresh(), $points, $by);
        } finally {
            $this->actingAs($signedIn);
        }
    }

    /** The order approved by the customer's marketing seat. */
    protected function accepted(SalesOrder $order): SalesOrder
    {
        app(ApprovalEngine::class)->approve($order->fresh(), $this->marketing);

        return $order->fresh();
    }

    /** An invoice of today (or another date), due on a date. */
    protected function billed(int $qty = 10, string $due = '2026-11-16', int $price = 150_000, ?string $date = null): SalesInvoice
    {
        return $this->invoice($qty, $price, date: $date, due: $due);
    }

    /** An invoice of ten pieces, with a service of 500.000 on it. */
    protected function billedWithService(): SalesInvoice
    {
        $service = $this->sampleItem(['number' => 'SVC-1', 'name' => 'Ongkos kirim', 'item_type' => ItemType::Service]);
        $invoice = $this->billed();
        $this->revise($invoice, fn (SalesInvoice $invoice) => $invoice->lines()->create(['sort' => 1, 'item_id' => $service->id, 'quantity' => 1, 'unit_id' => $service->unit1_id, 'base_quantity' => 1, 'unit_price' => 500_000, 'tax_code_id' => $this->vat->id]));

        return $invoice->fresh();
    }

    /** Changes a saved document as its edit page does. */
    protected function revise(Model $document, Closure $change): void
    {
        $document = $document->fresh();
        $before = $this->docs->beforeUpdate($document);
        $change($document);
        $document->refreshTotal();
        $this->docs->updated($document, $before);
    }

    /**
     * A receipt of the invoice: what it settles is the amount (the open balance, unless one is given), the credit of a
     * return included, and the discount beside it.
     */
    protected function pay(SalesInvoice $invoice, string $on, ?int $amount = null, int $discount = 0, ?SalesReturn $credit = null, array $header = []): SalesReceipt
    {
        $receipt = SalesReceipt::query()->create($header + ['number' => 'CB-'.uniqid(), 'trans_date' => $on, 'customer_id' => $invoice->customer_id, 'branch_id' => $invoice->branch_id,
            'bank_account_id' => Account::query()->ofType(AccountType::CashBank)->orderBy('no')->value('id'), 'amount' => 0, 'use_credit' => $credit !== null, 'created_by' => $this->finance->id]);
        $receipt->lines()->create(['sort' => 0, 'receivable_type' => 'sales_invoice', 'receivable_id' => $invoice->id, 'amount' => $amount ?? $invoice->fresh()->balance() - $discount, 'discount' => $discount]);
        if ($credit !== null) {
            $receipt->lines()->create(['sort' => 1, 'receivable_type' => 'sales_return', 'receivable_id' => $credit->id, 'amount' => $credit->fresh()->balance(), 'discount' => 0]);
        }
        $receipt->refreshTotal();
        $this->docs->created($receipt);

        return $receipt->fresh();
    }

    /** The whole invoice by giro: in hand on the date, not yet honoured by the bank. */
    protected function payByGiro(SalesInvoice $invoice, string $on): SalesReceipt
    {
        return $this->pay($invoice, $on, header: ['payment_method' => PaymentMethod::Cheque, 'cheque_no' => 'GR-'.uniqid(), 'cheque_date' => $on]);
    }

    /** Goods of an invoice, or of a delivery, back on a date, into the good or the damaged-goods warehouse. */
    protected function giveBack(SalesInvoice|Delivery $source, int $qty, string $on, bool $damaged = false): SalesReturn
    {
        $line = $source->lines()->first();
        $return = SalesReturn::query()->create(['number' => 'SR-'.uniqid(), 'trans_date' => $on, 'customer_id' => $source->customer_id, 'branch_id' => $source->branch_id, 'return_type' => $source instanceof Delivery ? 'delivery' : 'invoice',
            'source_type' => $source->getMorphClass(), 'source_id' => $source->id, 'taxable' => $source->taxable, 'inclusive_tax' => $source->inclusive_tax, 'created_by' => $this->owner->id]);
        $return->lines()->create(['sort' => 0, 'item_id' => $line->item_id, 'quantity' => $qty, 'unit_id' => $line->unit_id, 'base_quantity' => $qty, 'unit_price' => $line->unit_price, 'tax_code_id' => $line->tax_code_id,
            'warehouse_id' => $damaged ? DamagedGoods::warehouseFor($source->branch_id)->id : $line->warehouse_id]);
        $return->refreshTotal();
        $this->docs->created($return);

        return $return->fresh();
    }

    /** Goods sent out on a date, straight from stock. */
    protected function sentOut(int $qty, string $on): Delivery
    {
        $delivery = Delivery::query()->create(['number' => 'DO-'.uniqid(), 'trans_date' => $on, 'customer_id' => $this->customer->id, 'branch_id' => $this->customer->branch_id, 'taxable' => true, 'inclusive_tax' => false, 'created_by' => $this->owner->id]);
        $delivery->lines()->create(['sort' => 0, 'item_id' => $this->item->id, 'quantity' => $qty, 'unit_id' => $this->item->unit1_id, 'base_quantity' => $qty, 'unit_price' => 150_000, 'tax_code_id' => $this->vat->id, 'warehouse_id' => $this->gudangJakarta->id]);
        $delivery->refreshTotal();
        $this->docs->created($delivery);

        return $delivery->fresh();
    }

    /** An invoice of so many pieces of a delivery; with no due date given, the term counts from the delivery. */
    protected function billedFrom(Delivery $delivery, int $qty, string $on, ?string $due = '2026-11-16'): SalesInvoice
    {
        $line = $delivery->lines()->first();
        $invoice = SalesInvoice::query()->create(['number' => 'INV-'.uniqid(), 'trans_date' => $on, 'due_date' => $due, 'customer_id' => $delivery->customer_id, 'branch_id' => $delivery->branch_id, 'taxable' => true, 'inclusive_tax' => false, 'created_by' => $this->owner->id]);
        $invoice->lines()->create(['sort' => 0, 'item_id' => $line->item_id, 'quantity' => $qty, 'unit_id' => $line->unit_id, 'base_quantity' => $qty, 'unit_price' => $line->unit_price, 'tax_code_id' => $line->tax_code_id, 'warehouse_id' => $line->warehouse_id, 'source_line_type' => 'delivery_line', 'source_line_id' => $line->id]);
        $invoice->refreshTotal();
        $this->docs->created($invoice);

        return $invoice->fresh();
    }

    /** An invoice of so many pieces of an accepted order, straight from it, that may deduct a down payment; with no due date given, the term counts from the acceptance. */
    protected function invoicedFrom(SalesOrder $order, int $qty, string $on, ?string $due = null, ?SalesDownPayment $less = null, ?User $by = null): SalesInvoice
    {
        $line = $order->lines()->first();
        $invoice = SalesInvoice::query()->create(['number' => 'INV-'.uniqid(), 'trans_date' => $on, 'due_date' => $due, 'customer_id' => $order->customer_id, 'branch_id' => $order->branch_id, 'payment_term_id' => $order->payment_term_id, 'taxable' => $order->taxable, 'inclusive_tax' => $order->inclusive_tax, 'created_by' => ($by ?? $this->owner)->id]);
        $invoice->lines()->create(['sort' => 0, 'item_id' => $line->item_id, 'quantity' => $qty, 'unit_id' => $line->unit_id, 'base_quantity' => $qty, 'unit_price' => $line->unit_price, 'tax_code_id' => $line->tax_code_id, 'warehouse_id' => $line->warehouse_id, 'source_line_type' => 'sales_order_line', 'source_line_id' => $line->id]);
        if ($less !== null) {
            $invoice->downPayments()->create(['sales_down_payment_id' => $less->id, 'amount' => (int) $less->total]);
        }
        $invoice->refreshTotal();
        $this->docs->created($invoice);

        return $invoice->fresh();
    }

    protected function points(string $on = '2026-12-31'): int
    {
        return app(PointWallet::class)->of($this->customer->id, CarbonImmutable::parse($on))->points;
    }

    private function clock(string $at): void
    {
        Carbon::setTestNow($at);
        CarbonImmutable::setTestNow($at);
    }
}
