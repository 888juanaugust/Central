<?php

declare(strict_types=1);

namespace App\Client\Filament\Livewire;

use App\Domain\Access\HakAkses;
use App\Domain\Access\HakKhusus;
use App\Domain\Sales\CreditCheck;
use App\Filament\Resources\Sales\Customers\CustomerResource;
use App\Models\Sales\Customer;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The customer's credit at a glance: the limit, what it owes in every
 * company, its approved orders not yet invoiced, what is left, the oldest
 * unpaid invoice and where that stands against the notice and freeze days.
 * Only with the "see credit data" right; derived from CreditCheck, never stored.
 */
class CustomerCredit extends Component
{
    #[Locked]
    public int $customerId;

    public function mount(int $customerId): void
    {
        abort_unless(HakAkses::canSpecial(HakKhusus::SeeCreditData) && CustomerResource::getEloquentQuery()->whereKey($customerId)->exists(), 403);
        $this->customerId = $customerId;
    }

    /** @return array{limit: ?int, owed: int, elsewhere: array<int|string, int>, orders: int, left: ?int, oldest: int, notice: int, freeze: int, standing: string} */
    public function figures(): array
    {
        $customer = Customer::query()->with('parentCustomer')->findOrFail($this->customerId);
        $check = app(CreditCheck::class);
        $holder = $customer->credit_limit_mode === 'parent' && $customer->parentCustomer ? $customer->parentCustomer : $customer;
        $left = $check->remainingCredit($customer);
        $oldest = $check->oldestUnpaidDays($customer);
        $notice = $check->noticeDays();
        $freeze = $check->freezeDays();

        return [
            'limit' => $holder->credit_limit_amount_enabled ? (int) $holder->credit_limit_amount : null,
            'shared' => $holder->isNot($customer) ? $holder->name : null,
            'owed' => $check->exposure($customer),
            'elsewhere' => $check->exposureByCompany($customer),
            'orders' => $check->openOrders($customer),
            'left' => $left,
            'oldest' => $oldest,
            'notice' => $notice,
            'freeze' => $freeze,
            'standing' => match (true) {
                $freeze > 0 && $oldest > $freeze => 'frozen',
                $left !== null && $left < 0 => 'over',
                $notice > 0 && $oldest > $notice => 'notice',
                default => 'good',
            },
        ];
    }

    public function render(): View
    {
        return view('client.livewire.customer-credit', ['f' => $this->figures()]);
    }
}
