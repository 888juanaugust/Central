<?php

declare(strict_types=1);

namespace App\Client\Filament\Livewire;

use App\Domain\Access\HakAkses;
use App\Domain\Access\MenuKey;
use App\Domain\Shared\Format;
use App\Filament\Resources\Sales\SalesOrders\SalesOrderResource;
use App\Filament\Support\Columns\Rupiah;
use App\Filament\Support\Columns\Tanggal;
use App\Models\Sales\SalesOrder;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** The customer's sales orders, the newest first; a row opens the order in its own tab, for someone who may open it. */
class CustomerOrders extends CustomerTab
{
    public static function allowed(): bool
    {
        return HakAkses::can(MenuKey::SalesOrders);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modelLabel(__('Sales order'))
            ->query(fn () => SalesOrderResource::getEloquentQuery()->where('customer_id', $this->customerId))
            ->columns([
                TextColumn::make('number')->label(__('Number'))->searchable()->fontFamily('mono'),
                Tanggal::make('trans_date')->label(__('fields.trans_date'))->sortable(),
                TextColumn::make('approval_status')->label(__('Approval'))->badge()->formatStateUsing(fn (string $state) => Format::code($state, 'approval'))
                    ->color(fn (string $state) => match ($state) {
                        'approved' => 'success', 'rejected' => 'danger', default => 'warning'
                    }),
                TextColumn::make('status')->label(__('fields.status'))->badge()->formatStateUsing(fn (string $state) => __('status.fulfilment.'.$state))
                    ->color(fn (string $state) => match ($state) {
                        'processed' => 'success', 'partial' => 'warning', 'closed' => 'gray', default => 'info'
                    }),
                Rupiah::make('total')->label(__('fields.total')),
            ])
            ->defaultSort('trans_date', 'desc')
            ->recordUrl(fn (SalesOrder $record): ?string => SalesOrderResource::canEdit($record) ? SalesOrderResource::getUrl('edit', ['record' => $record]) : null)
            ->paginated([10, 25, 50])
            ->emptyStateHeading(__('No orders yet'));
    }
}
