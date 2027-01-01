<?php

declare(strict_types=1);

namespace App\Client\Modules;

use App\Client\Domain\Authorization\Authorizations;
use App\Client\Domain\Authorization\KeyDataGuard;
use App\Client\Models\AuthorizationRequest;
use App\Client\Screens\CentralScreen;
use App\Client\Shell\AuthorizationsSection;
use App\Domain\Access\HakAkses;
use App\Domain\Access\HakKhusus;
use App\Domain\Shared\PlainError;
use App\Filament\Shell\Waiting\WaitingRegistry;
use App\Filament\Support\DocumentPages;
use App\Models\Inventory\Item;
use App\Models\Inventory\ItemUnit;
use App\Models\Sales\Customer;
use App\Models\Sales\SalesInvoice;
use App\Modules\BaseModule;
use App\Modules\ModuleContext;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * The Owner's authorisation (Fitur Otoritas): deleting a sales invoice and
 * changing the key data of a customer or an item take the Owner's yes when
 * anyone else asks. Staff file a request; the Owner decides it on the
 * Authorization Requests screen. Always on. It boots before the customers
 * module, so a held-back customer type copies no terms.
 */
final class AuthorizationModule extends BaseModule
{
    public static function key(): string
    {
        return 'central-authorizations';
    }

    public static function menuKeys(): array
    {
        return [CentralScreen::Authorizations];
    }

    public static function morphMap(): array
    {
        return ['authorization_request' => AuthorizationRequest::class];
    }

    public static function boot(ModuleContext $context): void
    {
        $context->app->make(WaitingRegistry::class)->register(new AuthorizationsSection);

        foreach ([Customer::class, Item::class, ItemUnit::class] as $class) {
            $class::saving(fn (Model $model) => $context->app->make(KeyDataGuard::class)->holdBack($model));
            $class::saved(fn (Model $model) => $context->app->make(KeyDataGuard::class)->file($model));
        }

        // On a sales invoice, whoever may not delete a posted document asks the Owner to.
        DocumentPages::addHeaderAction(fn (): Action => Action::make('askDelete')
            ->label(__('Ask the Owner to delete'))->icon(Heroicon::OutlinedTrash)->color('danger')
            ->visible(fn (Model $record): bool => $record instanceof SalesInvoice
                && ! HakAkses::canSpecial(HakKhusus::DeletePostedTransactions)
                && $context->app->make(Authorizations::class)->waitingDelete($record) === null)
            ->modalHeading(fn (Model $record) => __('Ask the Owner to delete :number', ['number' => $record->getAttribute('number')]))
            ->modalDescription(__('The Owner decides on the Authorization Requests screen; the invoice stays until then.'))
            ->schema([Textarea::make('reason')->label(__('Reason'))->required()->maxLength(1000)])
            ->modalSubmitActionLabel(__('Ask the Owner'))
            ->action(function (Model $record, array $data) use ($context): void {
                try {
                    $context->app->make(Authorizations::class)->askDelete($record, auth()->user(), (string) $data['reason']);
                    Notification::make()->success()->title(__('Sent to the Owner'))->send();
                } catch (RuntimeException $e) {
                    Notification::make()->danger()->title(__('Cannot ask'))->body(PlainError::text($e))->send();
                }
            }));
    }
}
