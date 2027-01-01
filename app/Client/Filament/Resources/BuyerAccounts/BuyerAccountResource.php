<?php

declare(strict_types=1);

namespace App\Client\Filament\Resources\BuyerAccounts;

use App\Client\Filament\Resources\BuyerAccounts\Pages\ManageBuyerAccounts;
use App\Client\Models\CustomerUser;
use App\Client\Portal\Domain\BuyerAccounts;
use App\Client\Screens\CentralScreen;
use App\Domain\Access\BranchLimit;
use App\Domain\Access\Hak;
use App\Domain\Access\HakAkses;
use App\Domain\Shared\Format;
use App\Domain\Shared\PlainError;
use App\Filament\Support\MasterResource;
use App\Models\Sales\Customer;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

/** Buyer Accounts: the customers' logins to the portal — invited, edited, deactivated and, unused, deleted by staff. */
class BuyerAccountResource extends MasterResource
{
    protected static ?string $model = CustomerUser::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?string $modelLabel = 'Buyer account';

    public static function menuKey(): CentralScreen
    {
        return CentralScreen::BuyerAccounts;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['customer', 'createdBy']);
        $user = auth()->user();
        if ($user !== null && ! $user->isAdministrator()) {
            $query->whereHas('customer', fn (Builder $c) => BranchLimit::apply($c, $user));
        }

        return $query;
    }

    /** The form for a new account; an existing one changes name, phone and the switch, and the email for an administrator. */
    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('customer_id')->label(__('fields.customer'))
                ->options(fn () => BranchLimit::apply(Customer::query()->where('is_active', true)->orderBy('name'), auth()->user())->pluck('name', 'id'))
                ->searchable()->required()->native(false)
                ->disabled(fn (?CustomerUser $record) => $record !== null)->dehydrated(fn (?CustomerUser $record) => $record === null),
            TextInput::make('name')->label(__('fields.name'))->required()->maxLength(150),
            // The login address: set on the invitation, changed afterwards by an administrator alone.
            TextInput::make('email')->label(__('Email'))->email()->required()->maxLength(150)
                ->disabled(fn (?CustomerUser $record) => $record !== null && auth()->user()?->isAdministrator() !== true)
                ->dehydrated(fn (?CustomerUser $record) => $record === null || auth()->user()?->isAdministrator() === true)
                ->helperText(fn (?CustomerUser $record) => $record === null ? __('The invitation to set a password goes here.') : __('The buyer signs in with this address. After a change, send the invitation again or set the password.')),
            TextInput::make('phone')->label(__('Phone'))->tel()->maxLength(30),
            self::activeToggle()->visible(fn (?CustomerUser $record) => $record !== null),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('customer.name')->label(__('fields.customer'))->searchable()->weight('medium'),
                TextColumn::make('name')->label(__('fields.name'))->searchable(),
                TextColumn::make('email')->label(__('Email'))->searchable()->fontFamily('mono'),
                TextColumn::make('invited_at')->label(__('Invited'))->formatStateUsing(fn ($state) => Format::dateTime($state))->placeholder('—'),
                TextColumn::make('last_login_at')->label(__('Last sign-in'))->formatStateUsing(fn ($state) => Format::dateTime($state))->placeholder(__('never')),
                self::activeColumn(),
            ])
            ->filters([
                SelectFilter::make('customer_id')->label(__('fields.customer'))->options(fn () => Customer::query()->orderBy('name')->pluck('name', 'id'))->searchable(),
                self::activeFilter(),
            ])
            ->recordActions([
                EditAction::make()->label(__('Edit'))->slideOver()
                    ->using(function (CustomerUser $record, array $data): Model {
                        $service = app(BuyerAccounts::class);
                        if (array_key_exists('email', $data)) {
                            try {
                                $service->changeEmail($record, (string) $data['email'], auth()->user());
                            } catch (RuntimeException $e) {
                                Notification::make()->title(__('Cannot save'))->body(PlainError::text($e))->danger()->persistent()->send();
                                throw new Halt;
                            }
                        }
                        $record->forceFill(['name' => $data['name'], 'phone' => $data['phone'] ?? null])->save();
                        if (array_key_exists('is_active', $data)) {
                            $data['is_active'] ? $service->activate($record, auth()->user()) : $service->deactivate($record, auth()->user());
                        }

                        return $record->fresh();
                    }),
                Action::make('invite')->label(__('Send invitation'))->icon('heroicon-m-envelope')->color('gray')
                    ->visible(fn (CustomerUser $record) => $record->is_active && HakAkses::can(self::menuKey(), Hak::Update))
                    ->requiresConfirmation()
                    ->modalDescription(fn (CustomerUser $record) => __('A new set-password link goes to :email; earlier links stop working.', ['email' => $record->email]))
                    ->action(function (CustomerUser $record): void {
                        try {
                            app(BuyerAccounts::class)->sendInvitation($record);
                            Notification::make()->title(__('Invitation sent'))->success()->send();
                        } catch (RuntimeException $e) {
                            Notification::make()->title(__('Cannot invite'))->body(PlainError::text($e))->danger()->persistent()->send();
                        }
                    }),
                // For a buyer the invitation does not reach. An administrator's alone: the password is seen only here,
                // as it is typed or suggested, and is never stored where it can be read back.
                Action::make('setPassword')->label(__('Set password'))->icon('heroicon-m-key')->color('gray')
                    ->visible(fn () => auth()->user()?->isAdministrator() === true)
                    ->modalHeading(fn (CustomerUser $record) => __('Set the password of :email', ['email' => $record->email]))
                    ->modalDescription(__('The buyer signs in at /portal with this password and can change it on their profile. Hand it over privately; it is not shown again once saved.'))
                    ->modalSubmitActionLabel(__('Set password'))
                    ->schema([
                        TextInput::make('password')->label(__('New password'))
                            ->password()->revealable()->required()->rule(Password::defaults())
                            ->autocomplete('new-password')
                            ->helperText(__('12 characters or more. The eye shows what is typed.'))
                            ->suffixAction(Action::make('suggest')->label(__('Suggest a password'))->icon('heroicon-m-sparkles')
                                ->action(fn (Set $set) => $set('password', BuyerAccounts::suggestPassword()))),
                    ])
                    ->action(function (CustomerUser $record, array $data): void {
                        try {
                            app(BuyerAccounts::class)->setPassword($record, (string) $data['password'], auth()->user());
                            Notification::make()->title(__('Password set'))->body(__(':email signs in with the new password.', ['email' => $record->email]))->success()->send();
                        } catch (RuntimeException $e) {
                            Notification::make()->title(__('Cannot set the password'))->body(PlainError::text($e))->danger()->persistent()->send();
                        }
                    }),
                // Erasing is for a login nobody used for business (a wrong address, a duplicate); BuyerAccounts refuses the rest.
                DeleteAction::make()->label(__('Delete'))
                    ->visible(fn () => HakAkses::can(self::menuKey(), Hak::Delete))
                    ->modalDescription(fn (CustomerUser $record) => __(':email can no longer sign in to the portal. An account that placed orders or filed claims cannot be deleted; deactivate it instead.', ['email' => $record->email]))
                    ->using(function (CustomerUser $record): bool {
                        try {
                            app(BuyerAccounts::class)->delete($record, auth()->user());
                        } catch (RuntimeException $e) {
                            Notification::make()->title(__('Cannot delete'))->body(PlainError::text($e))->danger()->persistent()->send();
                            throw new Halt;
                        }

                        return true;
                    }),
            ])
            ->emptyStateHeading(__('No buyer accounts'))
            ->emptyStateDescription(__('Invite a person at a customer; they set their password from the email and sign in at /portal.'));
    }

    public static function getPages(): array
    {
        return ['index' => ManageBuyerAccounts::route('/')];
    }
}
