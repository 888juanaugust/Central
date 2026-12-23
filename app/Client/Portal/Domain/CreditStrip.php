<?php

declare(strict_types=1);

namespace App\Client\Portal\Domain;

use App\Client\Domain\Debt\DebtNotices;
use App\Domain\Sales\Contracts\AgingDate;
use App\Domain\Sales\CreditCheck;
use App\Domain\Sales\CreditScope;
use App\Models\Sales\Customer;
use App\Models\Sales\SalesInvoice;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * What a buyer sees above every page: free credit, what they owe, what is
 * on order, and the state of their account — fine, a notice (an invoice past
 * the notice days, with the day the account freezes) or frozen.
 */
final class CreditStrip
{
    public function __construct(private readonly CreditCheck $credit, private readonly CartEstimate $estimate, private readonly DebtNotices $notices) {}

    /** @return array{free_credit: ?int, exposure: int, elsewhere: array<string, int>, open_orders: int, oldest_days: int, state: string, freezes_on: ?CarbonInterface, oldest: ?SalesInvoice, oldest_number: string} */
    public function of(Customer $customer): array
    {
        $oldestDays = $this->credit->oldestUnpaidDays($customer);
        // The oldest by the day it ages from (the acceptance), the same day the freeze counts from, in whichever company holds it.
        [$oldest, $heldBy] = $this->oldest($customer);
        $freeze = $this->credit->freezeDays();
        $notice = $this->credit->noticeDays();
        $state = match (true) {
            $freeze > 0 && $oldestDays > $freeze => 'frozen',
            $notice > 0 && $oldestDays > $notice => 'notice',
            default => 'fine',
        };

        return [
            'free_credit' => $this->estimate->freeCredit($customer),
            'exposure' => $this->credit->exposure($customer),
            'elsewhere' => $this->credit->exposureByCompany($customer),
            'open_orders' => $this->credit->openOrders($customer),
            'oldest_days' => $oldestDays,
            'state' => $state,
            'freezes_on' => $oldest !== null && $state === 'notice' ? $this->freezesOn($oldest, $heldBy, $freeze) : null,
            'oldest' => $oldest,
            'oldest_number' => $oldest === null ? '—' : ($heldBy === '' ? $oldest->number : $oldest->number.' ('.$heldBy.')'),
        ];
    }

    /**
     * Another company's invoice is read as its own books stored it: nothing of
     * it is looked up or saved here, where its id belongs to another invoice.
     */
    private function freezesOn(SalesInvoice $oldest, string $heldBy, int $freeze): ?CarbonInterface
    {
        if ($heldBy === '') {
            return $this->notices->freezesOn($oldest);
        }

        return $freeze > 0 ? CarbonImmutable::parse((string) $oldest->ages_from)->addDays($freeze + 1) : null;
    }

    /** @return array{0: ?SalesInvoice, 1: string} the oldest unpaid invoice and the company holding it ('' for this one) */
    private function oldest(Customer $customer): array
    {
        $column = app(AgingDate::class)->issuedColumn();
        $found = app(CreditScope::class)->each(fn () => SalesInvoice::query()->where('customer_id', $customer->id)->where('payment_status', '!=', 'paid')
            ->selectRaw("*, {$column} AS ages_from")->orderByRaw($column)->first());
        $found = array_filter($found);
        uasort($found, fn (SalesInvoice $a, SalesInvoice $b) => strcmp((string) $a->ages_from, (string) $b->ages_from));
        $company = array_key_first($found);

        return $company === null ? [null, ''] : [$found[$company], (string) $company];
    }
}
