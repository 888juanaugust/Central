<?php

declare(strict_types=1);

namespace App\Client\Filament\Livewire;

use App\Client\Domain\Claims\ClaimStatus;
use App\Client\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Client\Filament\Resources\ReturnClaims\ReturnClaimResource;
use App\Client\Filament\Resources\SettlementClaims\SettlementClaimResource;
use App\Client\Screens\CentralScreen;
use App\Domain\Access\HakAkses;
use App\Domain\Shared\Format;
use App\Filament\Support\Columns\Rupiah;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

/**
 * The customer's claims of every kind the user may read — settlement, return
 * and expense — the newest first, each read through its own screen's query
 * (branches and seat); a row opens the claim in its own tab.
 */
class CustomerClaims extends CustomerTab
{
    public static function allowed(): bool
    {
        return HakAkses::can(CentralScreen::SettlementClaims) || HakAkses::can(CentralScreen::ReturnClaims) || HakAkses::can(CentralScreen::ExpenseClaims);
    }

    /** @return Collection<string, array<string, mixed>> */
    public function rows(): Collection
    {
        $rows = collect();
        if (HakAkses::can(CentralScreen::SettlementClaims)) {
            foreach (SettlementClaimResource::getEloquentQuery()->with('invoice')->where('customer_id', $this->customerId)->get() as $claim) {
                $rows->push(['key' => 's'.$claim->id, 'kind' => __('Settlement claim'), 'reference' => $claim->invoice?->number ?? '—', 'amount' => (int) $claim->amount, 'filed' => $claim->created_at?->toDateString(), 'status' => $claim->status, 'url' => SettlementClaimResource::getUrl('view', ['record' => $claim])]);
            }
        }
        if (HakAkses::can(CentralScreen::ReturnClaims)) {
            foreach (ReturnClaimResource::getEloquentQuery()->with('invoice')->where('customer_id', $this->customerId)->get() as $claim) {
                $rows->push(['key' => 'r'.$claim->id, 'kind' => __('Return claim'), 'reference' => $claim->invoice?->number ?? '—', 'amount' => null, 'filed' => $claim->created_at?->toDateString(), 'status' => $claim->status, 'url' => ReturnClaimResource::getUrl('view', ['record' => $claim])]);
            }
        }
        if (HakAkses::can(CentralScreen::ExpenseClaims)) {
            foreach (ExpenseClaimResource::getEloquentQuery()->where('customer_id', $this->customerId)->get() as $claim) {
                $rows->push(['key' => 'e'.$claim->id, 'kind' => __('Expense claim'), 'reference' => (string) $claim->description, 'amount' => (int) $claim->amount, 'filed' => $claim->trans_date?->toDateString() ?? $claim->created_at?->toDateString(), 'status' => $claim->status, 'url' => ExpenseClaimResource::getUrl('view', ['record' => $claim])]);
            }
        }

        return $rows->sortByDesc('filed')->keyBy('key');
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(fn () => $this->rows())
            ->columns([
                TextColumn::make('kind')->label(__('Kind')),
                TextColumn::make('reference')->label(__('Invoice or description'))->limit(40),
                Rupiah::make('amount')->label(__('Amount'))->sortable(false)->placeholder('—'),
                TextColumn::make('filed')->label(__('Filed'))->formatStateUsing(fn ($state) => $state ? Format::date($state) : ''),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (string $state) => ClaimStatus::label($state))
                    ->color(fn (string $state) => ClaimStatus::color($state)),
            ])
            ->recordUrl(fn (array $record) => $record['url'])
            ->paginated([10, 25, 50])
            ->emptyStateHeading(__('No claims yet'));
    }
}
