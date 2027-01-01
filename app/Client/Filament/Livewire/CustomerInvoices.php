<?php

declare(strict_types=1);

namespace App\Client\Filament\Livewire;

use App\Domain\Access\HakAkses;
use App\Domain\Access\HakKhusus;
use App\Domain\Access\MenuKey;
use App\Domain\Sales\Contracts\AgingDate;
use App\Domain\Sales\CreditCheck;
use App\Filament\Resources\Sales\SalesInvoices\SalesInvoiceResource;
use App\Filament\Support\Columns\Rupiah;
use App\Filament\Support\Columns\Tanggal;
use App\Models\Sales\SalesInvoice;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/** The customer's sales invoices, the newest first, with what is still owed and how old it is; a row opens the invoice in its own tab, for someone who may open it. */
class CustomerInvoices extends CustomerTab
{
    public static function allowed(): bool
    {
        return HakAkses::can(MenuKey::SalesInvoices);
    }

    public function table(Table $table): Table
    {
        $aging = app(AgingDate::class);

        return $table
            ->modelLabel(__('Sales invoice'))
            ->query(fn () => SalesInvoiceResource::getEloquentQuery()->where('customer_id', $this->customerId))
            ->columns([
                TextColumn::make('number')->label(__('Number'))->searchable()->fontFamily('mono'),
                Tanggal::make('trans_date')->label(__('fields.trans_date'))->sortable(),
                Tanggal::make('due_date')->label(__('Due date'))->placeholder('—'),
                TextColumn::make('payment_status')->label(__('fields.status'))->badge()
                    ->formatStateUsing(fn (string $state) => __('status.payment.'.($state === 'partial' ? 'partially_paid' : $state)))
                    ->color(fn (string $state) => match ($state) {
                        'paid' => 'success', 'partial' => 'warning', default => 'gray'
                    }),
                TextColumn::make('age')->label(__('Age (days)'))->alignEnd()
                    ->state(fn (SalesInvoice $r) => $r->payment_status === 'paid' ? '' : (string) $aging->issued($r)->diffInDays(today()))
                    ->color(fn (SalesInvoice $r) => HakAkses::canSpecial(HakKhusus::SeeCreditData) && ($notice = app(CreditCheck::class)->noticeDays()) > 0 && $r->payment_status !== 'paid' && $aging->issued($r)->diffInDays(today()) > $notice ? 'danger' : null),
                Rupiah::make('total')->label(__('fields.total')),
                Rupiah::make('balance')->label(__('Balance'))->sortable(false)->state(fn (SalesInvoice $r) => max(0, $r->balance())),
            ])
            ->defaultSort('trans_date', 'desc')
            ->filters([
                SelectFilter::make('payment_status')->label(__('fields.status'))->options([
                    'unpaid' => __('status.payment.unpaid'), 'partial' => __('status.payment.partially_paid'), 'paid' => __('status.payment.paid'),
                ]),
            ])
            ->recordUrl(fn (SalesInvoice $record): ?string => SalesInvoiceResource::canEdit($record) ? SalesInvoiceResource::getUrl('edit', ['record' => $record]) : null)
            ->paginated([10, 25, 50])
            ->emptyStateHeading(__('No invoices yet'));
    }
}
