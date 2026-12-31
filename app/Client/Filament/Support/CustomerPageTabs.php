<?php

declare(strict_types=1);

namespace App\Client\Filament\Support;

use App\Client\Filament\Livewire\CustomerClaims;
use App\Client\Filament\Livewire\CustomerCredit;
use App\Client\Filament\Livewire\CustomerInvoices;
use App\Client\Filament\Livewire\CustomerOrders;
use App\Client\Filament\Livewire\CustomerPointsTab;
use App\Domain\Access\HakAkses;
use App\Domain\Access\HakKhusus;
use App\Models\Sales\Customer;
use Closure;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;

/**
 * The customer's page gathers what is known of the customer: after its own
 * tabs, its orders, invoices, credit, points and claims, each loaded when opened, each
 * only for a saved customer and only with the right to read it. The menus stay.
 */
final class CustomerPageTabs
{
    /** @return list<Tab> */
    public static function make(): array
    {
        return [
            self::tab('orders', __('Orders'), Heroicon::OutlinedShoppingBag, CustomerOrders::class, fn () => CustomerOrders::allowed()),
            self::tab('invoices', __('Invoices'), Heroicon::OutlinedDocumentText, CustomerInvoices::class, fn () => CustomerInvoices::allowed()),
            self::tab('credit', __('Credit'), Heroicon::OutlinedCreditCard, CustomerCredit::class, fn () => HakAkses::canSpecial(HakKhusus::SeeCreditData)),
            self::tab('points', __('Points'), Heroicon::OutlinedStar, CustomerPointsTab::class, fn () => CustomerPointsTab::allowed()),
            self::tab('claims', __('Claims'), Heroicon::OutlinedClipboardDocumentCheck, CustomerClaims::class, fn () => CustomerClaims::allowed()),
        ];
    }

    private static function tab(string $key, string $label, Heroicon $icon, string $component, Closure $allowed): Tab
    {
        return Tab::make($label)
            ->icon($icon)
            ->extraAttributes(['data-customer-tab' => $key])
            ->visible(fn (?Customer $record) => $record?->exists === true && $allowed())
            ->schema([
                Livewire::make($component, fn (Customer $record) => ['customerId' => $record->getKey()])->key("customer-{$key}")->lazy(),
            ]);
    }
}
