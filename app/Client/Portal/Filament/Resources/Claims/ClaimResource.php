<?php

declare(strict_types=1);

namespace App\Client\Portal\Filament\Resources\Claims;

use App\Client\Domain\Claims\ClaimStatus;
use App\Client\Models\ReturnClaim;
use App\Client\Portal\Filament\Resources\Claims\Pages\ListClaims;
use App\Client\Portal\Filament\Support\PortalResource;
use App\Client\Portal\Filament\Support\ScopedToBuyer;
use App\Filament\Support\Columns\Tanggal;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Claims: the return claims on this customer's invoices, from the portal or from the sales, and where each stands. */
class ClaimResource extends PortalResource
{
    use ScopedToBuyer;

    protected static ?string $model = ReturnClaim::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected static ?string $slug = 'claims';

    protected static ?int $navigationSort = 50;

    public static function getNavigationLabel(): string
    {
        return __('Claims');
    }

    public static function getModelLabel(): string
    {
        return __('Claim');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Claims');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['invoice', 'salesReturn']))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('id')->label(__('Claim'))->formatStateUsing(fn ($state) => '#'.$state)->fontFamily('mono'),
                Tanggal::make('created_at')->label(__('Filed on')),
                TextColumn::make('invoice.number')->label(__('Invoice No.'))->fontFamily('mono')->searchable(),
                TextColumn::make('reason')->label(__('What is wrong'))->wrap()->limit(80),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (string $state) => ClaimStatus::label($state))
                    ->color(fn (string $state) => ClaimStatus::color($state)),
                TextColumn::make('decision_note')->label(__('Note'))->placeholder('—')->wrap()->limit(80),
                Tanggal::make('decided_at')->label(__('Decided on'))->placeholder('—'),
            ])
            ->recordActions([])
            ->emptyStateHeading(__('No claims'))
            ->emptyStateDescription(__('Open an invoice to file a claim on goods that came damaged, short or wrong.'));
    }

    public static function getPages(): array
    {
        return ['index' => ListClaims::route('/')];
    }
}
