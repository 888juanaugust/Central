<?php

declare(strict_types=1);

namespace App\Client\Portal\Filament\Resources\Invoices\Pages;

use App\Client\Domain\Claims\ReturnClaims;
use App\Client\Models\ReturnClaimPhoto;
use App\Client\Portal\Domain\PortalClaims;
use App\Client\Portal\Filament\Resources\Invoices\InvoiceResource;
use App\Client\Portal\Portal;
use App\Client\Portal\PortalDocuments;
use App\Domain\Shared\Format;
use App\Domain\Shared\PlainError;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Exceptions\Halt;
use RuntimeException;

/** One invoice: its lines and totals, what was paid, what is still open, and the PDF. */
class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    protected string $view = 'client.portal.resources.invoices.view';

    public function getTitle(): string
    {
        return (string) $this->record->number;
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->claimAction(),
            Action::make('pdf')->label(__('Invoice PDF'))->icon('heroicon-m-arrow-down-tray')->color('gray')
                ->url(fn () => PortalDocuments::url($this->record), shouldOpenInNewTab: true),
        ];
    }

    /** The terms of sale's claim: what came wrong, how much of each line, and photos; within the claim days of receiving the goods. */
    private function claimAction(): Action
    {
        $claims = app(PortalClaims::class);

        return Action::make('claim')
            ->label(__('File a claim'))
            ->icon('heroicon-m-exclamation-triangle')
            ->color('warning')
            ->visible(fn () => $claims->canClaim(Portal::buyer(), $this->record))
            ->modalHeading(fn () => __('Claim on :number', ['number' => $this->record->number]))
            ->modalDescription(fn () => __('Claims on this invoice close on :date. Enter only what came damaged, short or wrong; we check it with you before anything comes back.', ['date' => Format::date($claims->deadline($this->record))]))
            ->modalSubmitActionLabel(__('Send the claim'))
            ->fillForm(fn () => ['lines' => $this->record->lines()->with(['item', 'unit'])->orderBy('sort')->get()
                ->filter(fn ($line) => app(ReturnClaims::class)->returnable($line)->isPositive())
                ->map(fn ($line) => [
                    'line_id' => $line->id,
                    'item' => trim(($line->item?->number ?? '').' — '.($line->item?->name ?? '')),
                    'invoiced' => Format::quantity((string) $line->quantity).' '.($line->unit?->name ?? ''),
                    'quantity' => null,
                ])->values()->all()])
            ->schema([
                Select::make('problem')->label(__('What is wrong'))->options(PortalClaims::problemLabels())->required()->native(false),
                Repeater::make('lines')->label(__('Items'))->schema([
                    Hidden::make('line_id'),
                    TextInput::make('item')->label(__('Item'))->disabled()->dehydrated(false)->columnSpan(2),
                    TextInput::make('invoiced')->label(__('On the invoice'))->disabled()->dehydrated(false),
                    TextInput::make('quantity')->label(__('Quantity claimed'))->numeric()->minValue(0),
                ])->columns(['default' => 1, 'md' => 4])->addable(false)->deletable(false)->reorderable(false),
                Textarea::make('note')->label(__('Note'))->rows(2)->maxLength(500),
                FileUpload::make('photos')->label(__('Photos of the goods'))->helperText(__('One to :max photos; the surat jalan number in view helps.', ['max' => PortalClaims::MAX_PHOTOS]))
                    ->image()->acceptedFileTypes(ReturnClaimPhoto::TYPES)->multiple()->minFiles(1)->maxFiles(PortalClaims::MAX_PHOTOS)->maxSize(5120)
                    ->disk(ReturnClaimPhoto::DISK)->directory(ReturnClaimPhoto::DIRECTORY)->visibility('private')->required(),
            ])
            ->action(function (array $data) use ($claims): void {
                $quantities = collect($data['lines'] ?? [])->mapWithKeys(fn (array $row) => [(int) $row['line_id'] => $row['quantity'] ?? null])->all();
                try {
                    $claim = $claims->file(Portal::buyer(), $this->record, $quantities, (string) $data['problem'], $data['note'] ?? null, array_values((array) ($data['photos'] ?? [])));
                } catch (RuntimeException $e) {
                    Notification::make()->title(__('The claim was not sent'))->body(PlainError::text($e))->danger()->send();

                    throw new Halt;
                }
                Notification::make()->title(__('Claim #:id sent', ['id' => $claim->id]))->body(__('Your sales will contact you; the status shows under Claims.'))->success()->send();
            });
    }
}
