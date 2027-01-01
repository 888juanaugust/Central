<?php

declare(strict_types=1);

namespace App\Client\Filament\Widgets;

use App\Client\Domain\Authorization\OwnersCall;
use App\Domain\Access\BranchLimit;
use App\Domain\Access\Hak;
use App\Domain\Access\HakAkses;
use App\Domain\Access\MenuKey;
use App\Filament\Resources\Sales\SalesInvoices\SalesInvoiceResource;
use App\Filament\Support\Columns\Rupiah;
use App\Filament\Support\Columns\Tanggal;
use App\Models\Approval\ApprovalRequest;
use App\Models\Sales\SalesInvoice;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/** The sales invoices waiting for the Owner: sold below cost, or revised after their first save. */
class InvoicesAwaitingOwner extends TableWidget
{
    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->isAdministrator() || app(HakAkses::class)->allows($user, MenuKey::SalesInvoices, Hak::View));
    }

    public function table(Table $table): Table
    {
        $call = app(OwnersCall::class);

        return $table
            ->modelLabel(__('Sales invoice'))
            ->heading(__('Sales invoices waiting for the Owner'))
            ->query(fn () => BranchLimit::apply(SalesInvoice::query()->with('customer')->whereIn('id', ApprovalRequest::query()
                ->where('approvable_type', (new SalesInvoice)->getMorphClass())
                ->where('status', ApprovalRequest::AWAITING)->whereNull('superseded_at')->select('approvable_id')), auth()->user()))
            ->columns([
                TextColumn::make('number')->label(__('Invoice No.'))->fontFamily('mono')->weight('medium')->searchable(),
                Tanggal::make('trans_date')->label(__('fields.trans_date')),
                TextColumn::make('customer.name')->label(__('fields.customer')),
                Rupiah::make('total')->label(__('fields.total')),
                TextColumn::make('why')->label(__('Why'))->badge()->color('warning')
                    ->state(fn (SalesInvoice $r): array => array_map(fn (string $reason) => OwnersCall::reasonLabels()[$reason], $call->reasons($r))),
            ])
            ->defaultSort('trans_date')
            ->recordActions([
                Action::make('open')->label(__('Open invoice'))->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->visible(fn (SalesInvoice $r): bool => SalesInvoiceResource::canEdit($r))
                    ->url(fn (SalesInvoice $r) => SalesInvoiceResource::getUrl('edit', ['record' => $r]))->openUrlInNewTab(),
            ])
            ->paginated([5, 10, 25])
            ->emptyStateHeading(__('No invoice is waiting for the Owner'));
    }
}
