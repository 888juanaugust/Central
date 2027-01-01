<?php

declare(strict_types=1);

namespace App\Client\Modules;

use App\Client\Console\PruneCartsCommand;
use App\Client\Filament\Resources\BuyerAccounts\BuyerAccountResource;
use App\Client\Models\CustomerUser;
use App\Client\Models\PortalCart;
use App\Client\Models\PortalCartLine;
use App\Client\Portal\Domain\BuyerAccounts;
use App\Client\Screens\CentralScreen;
use App\Client\Seeders\PortalUserSeeder;
use App\Domain\Shared\PlainError;
use App\Filament\Resources\Sales\Customers\Pages\EditCustomer;
use App\Filament\Support\RecordPages;
use App\Models\Sales\Customer;
use App\Modules\BaseModule;
use App\Modules\ModuleContext;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * The buyer portal's staff side: the buyer accounts staff invite, and the
 * Portal system user in whose name the portal writes. The panel itself is
 * registered by the client service provider. Always on.
 */
final class PortalModule extends BaseModule
{
    public static function key(): string
    {
        return 'central-portal';
    }

    public static function menuKeys(): array
    {
        return [CentralScreen::BuyerAccounts];
    }

    public static function morphMap(): array
    {
        return ['customer_user' => CustomerUser::class, 'portal_cart' => PortalCart::class, 'portal_cart_line' => PortalCartLine::class];
    }

    public static function boot(ModuleContext $context): void
    {
        // On the customer form, whoever may invite buyers invites one for this customer.
        RecordPages::addHeaderAction(EditCustomer::class, fn (): Action => Action::make('inviteBuyer')
            ->label(__('Invite a buyer'))->icon(Heroicon::OutlinedEnvelope)->color('gray')
            ->visible(fn (Model $record): bool => $record instanceof Customer && $record->is_active && BuyerAccountResource::canCreate())
            ->modalHeading(fn (Model $record) => __('Invite a buyer for :name', ['name' => $record->getAttribute('name')]))
            ->modalDescription(fn (Model $record) => self::inviteDescription($record))
            ->fillForm(fn (Model $record): array => self::inviteDefaults($record))
            ->schema([
                TextInput::make('name')->label(__('fields.name'))->required()->maxLength(150),
                TextInput::make('email')->label(__('Email'))->email()->required()->maxLength(150)
                    ->helperText(__('The invitation to set a password goes here.')),
                TextInput::make('phone')->label(__('Phone'))->tel()->maxLength(30),
            ])
            ->modalSubmitActionLabel(__('Send invitation'))
            ->action(function (Model $record, array $data) use ($context): void {
                try {
                    $buyer = $context->app->make(BuyerAccounts::class)->invite($record->refresh(), (string) $data['name'], (string) $data['email'], $data['phone'] ?? null, auth()->user());
                    Notification::make()->success()->title(__('Invitation sent to :email', ['email' => $buyer->email]))->send();
                } catch (RuntimeException $e) {
                    Notification::make()->title(__('Cannot invite'))->body(PlainError::text($e))->danger()->persistent()->send();
                }
            }));
    }

    /** The customer's first contact with an email, else the customer's own name and email. */
    private static function inviteDefaults(Model $customer): array
    {
        $contact = $customer instanceof Customer ? $customer->contacts()->whereNotNull('email')->where('email', '!=', '')->orderBy('sort')->first() : null;

        return $contact !== null
            ? ['name' => $contact->name, 'email' => $contact->email, 'phone' => $contact->mobile_phone]
            : ['name' => $customer->getAttribute('name'), 'email' => $customer->getAttribute('email'), 'phone' => $customer->getAttribute('mobile_phone')];
    }

    private static function inviteDescription(Model $customer): string
    {
        $logins = CustomerUser::query()->where('customer_id', $customer->getKey())->orderBy('email')->pluck('email');

        return $logins->isEmpty()
            ? __('No one at this customer signs in to the portal yet.')
            : __('Already in the portal: :emails', ['emails' => $logins->implode(', ')]);
    }

    public static function defaultSeeders(): array
    {
        return [PortalUserSeeder::class];
    }

    public static function commands(): array
    {
        return [PruneCartsCommand::class];
    }

    public static function schedule(Schedule $schedule): void
    {
        $schedule->command('central:prune-carts')->dailyAt('01:00')->withoutOverlapping()->onOneServer();
    }
}
