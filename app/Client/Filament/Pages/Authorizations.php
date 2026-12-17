<?php

declare(strict_types=1);

namespace App\Client\Filament\Pages;

use App\Client\Domain\Authorization\Authorizations as Service;
use App\Client\Domain\Authorization\KeyData;
use App\Client\Filament\Widgets\InvoicesAwaitingOwner;
use App\Client\Models\AuthorizationRequest;
use App\Client\Screens\CentralScreen;
use App\Domain\Shared\Format;
use App\Filament\Resources\Inventory\Items\ItemResource;
use App\Filament\Resources\Sales\Customers\CustomerResource;
use App\Filament\Resources\Sales\SalesInvoices\SalesInvoiceResource;
use App\Filament\Support\Columns\Tanggal;
use App\Filament\Support\ErpPage;
use App\Models\Inventory\Item;
use App\Models\Sales\Customer;
use App\Models\Sales\SalesInvoice;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use RuntimeException;

/**
 * Permintaan Otorisasi: what staff asked the Owner to allow (delete a sales
 * invoice, change a customer's or an item's key data) and the decisions.
 * The Owner sees every request and decides; anyone else sees what they
 * asked and may withdraw it while it waits. Above, the sales invoices
 * waiting for the Owner's approval.
 */
class Authorizations extends ErpPage implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'client.pages.authorizations';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    public static function menuKey(): CentralScreen
    {
        return CentralScreen::Authorizations;
    }

    protected function getHeaderWidgets(): array
    {
        return [InvoicesAwaitingOwner::class];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => AuthorizationRequest::query()->with(['requester', 'decider', 'subject'])->visibleTo(auth()->user()))
            ->columns([
                Tanggal::make('created_at')->label(__('Asked on'))->sortable(),
                TextColumn::make('kind')->label(__('Request type'))->badge()->color('gray')
                    ->formatStateUsing(fn (string $state) => AuthorizationRequest::kindLabels()[$state] ?? $state),
                TextColumn::make('subject_label')->label(__('For'))->searchable()->weight('medium'),
                TextColumn::make('what')->label(__('Details'))->listWithLineBreaks()->wrap()->placeholder('—')
                    ->state(fn (AuthorizationRequest $r): array => self::describe($r)),
                TextColumn::make('requester.name')->label(__('Asked by')),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (string $state) => AuthorizationRequest::statusLabels()[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        AuthorizationRequest::WAITING => 'warning', AuthorizationRequest::APPROVED => 'success', AuthorizationRequest::REJECTED => 'danger', default => 'gray'
                    }),
                TextColumn::make('decided')->label(__('Decided'))->placeholder('—')
                    ->state(fn (AuthorizationRequest $r) => $r->decided_at ? trim(($r->decider?->name ?? '').' · '.Format::date($r->decided_at), ' ·') : null)
                    ->description(fn (AuthorizationRequest $r) => $r->decision_note),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')->label(__('Status'))->options(AuthorizationRequest::statusLabels())->default(AuthorizationRequest::WAITING),
                SelectFilter::make('kind')->label(__('Request type'))->options(AuthorizationRequest::kindLabels()),
            ])
            ->recordActions([
                Action::make('approve')->label(__('Approve'))->icon(Heroicon::OutlinedCheck)->color('success')
                    ->visible(fn (AuthorizationRequest $r) => self::decides($r))
                    ->requiresConfirmation()
                    ->modalDescription(fn (AuthorizationRequest $r) => $r->kind === AuthorizationRequest::DELETE_INVOICE
                        ? __('The invoice :number is deleted, with its postings.', ['number' => $r->subject_label])
                        : __('The change is written to :subject.', ['subject' => $r->subject_label]))
                    ->schema([Textarea::make('note')->label(__('Note'))->maxLength(1000)])
                    ->action(function (AuthorizationRequest $r, array $data): void {
                        try {
                            $status = app(Service::class)->approve($r, auth()->user(), $data['note'] ?? null);
                            $status === AuthorizationRequest::APPROVED
                                ? Notification::make()->success()->title(__('Approved'))->send()
                                : Notification::make()->warning()->title(__('Not applied'))->body($r->fresh()->decision_note)->send();
                        } catch (RuntimeException $e) {
                            Notification::make()->danger()->title(__('Cannot approve'))->body($e->getMessage())->persistent()->send();
                        }
                    }),
                Action::make('reject')->label(__('Reject'))->icon(Heroicon::OutlinedXMark)->color('danger')
                    ->visible(fn (AuthorizationRequest $r) => self::decides($r))
                    ->schema([Textarea::make('note')->label(__('Reason'))->required()->maxLength(1000)])
                    ->action(function (AuthorizationRequest $r, array $data): void {
                        try {
                            app(Service::class)->reject($r, auth()->user(), $data['note']);
                            Notification::make()->success()->title(__('Rejected'))->send();
                        } catch (RuntimeException $e) {
                            Notification::make()->danger()->title(__('Cannot reject'))->body($e->getMessage())->send();
                        }
                    }),
                Action::make('withdraw')->label(__('Withdraw'))->icon(Heroicon::OutlinedArrowUturnLeft)->color('gray')
                    ->visible(fn (AuthorizationRequest $r) => $r->isWaiting() && (int) $r->requested_by === (int) auth()->id())
                    ->requiresConfirmation()
                    ->action(function (AuthorizationRequest $r): void {
                        try {
                            app(Service::class)->withdraw($r, auth()->user());
                            Notification::make()->success()->title(__('Withdrawn'))->send();
                        } catch (RuntimeException $e) {
                            Notification::make()->danger()->title(__('Cannot withdraw'))->body($e->getMessage())->send();
                        }
                    }),
                Action::make('open')->label(__('Open record'))->icon(Heroicon::OutlinedArrowTopRightOnSquare)->color('gray')
                    ->visible(fn (AuthorizationRequest $r) => $r->subject !== null)
                    ->url(fn (AuthorizationRequest $r) => match (true) {
                        $r->subject instanceof SalesInvoice => SalesInvoiceResource::getUrl('edit', ['record' => $r->subject]),
                        $r->subject instanceof Customer => CustomerResource::getUrl('edit', ['record' => $r->subject]),
                        $r->subject instanceof Item => ItemResource::getUrl('edit', ['record' => $r->subject]),
                        default => null,
                    })->openUrlInNewTab(),
            ])
            ->emptyStateHeading(__('No request for authorisation'));
    }

    private static function decides(AuthorizationRequest $request): bool
    {
        $user = auth()->user();

        return $request->isWaiting() && $user !== null && $user->isAdministrator() && (int) $request->requested_by !== (int) $user->id;
    }

    /** @return list<string> "Field: from → to" per change, then the reason */
    private static function describe(AuthorizationRequest $request): array
    {
        $subject = $request->subject;
        $lines = $subject === null || $request->changes === null ? [] : array_map(fn (string $field, array $change) => __(':field: :from → :to', [
            'field' => KeyData::label($subject, $field),
            'from' => KeyData::display($subject, $field, $change['from']),
            'to' => KeyData::display($subject, $field, $change['to']),
        ]), array_keys($request->changes), $request->changes);

        return $request->reason !== null ? [...$lines, __('Reason: :reason', ['reason' => $request->reason])] : $lines;
    }
}
