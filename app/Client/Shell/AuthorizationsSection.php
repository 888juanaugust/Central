<?php

declare(strict_types=1);

namespace App\Client\Shell;

use App\Client\Filament\Pages\Authorizations;
use App\Client\Models\AuthorizationRequest;
use App\Client\Screens\CentralScreen;
use App\Filament\Shell\Menu;
use App\Filament\Shell\Waiting\ListedSection;
use App\Filament\Shell\Waiting\WaitingRow;
use App\Models\User;

/** The requests for authorisation the user may decide, newest first; whoever only asked sees them on the screen. */
final class AuthorizationsSection extends ListedSection
{
    public function key(): string
    {
        return 'authorizations';
    }

    public function label(): string
    {
        return __('Authorizations');
    }

    protected function all(User $user): array
    {
        return AuthorizationRequest::query()->with('requester')->visibleTo($user)
            ->where('status', AuthorizationRequest::WAITING)
            ->latest()->latest('id')->get()
            ->filter(fn (AuthorizationRequest $request): bool => $request->decidableBy($user))
            ->map(fn (AuthorizationRequest $request): WaitingRow => new WaitingRow(
                party: $request->requester?->name ?? '',
                number: $request->subject_label,
                amount: null,
                at: $request->created_at,
                url: Menu::path(Authorizations::getUrl()),
                screen: CentralScreen::Authorizations->value,
            ))->values()->all();
    }
}
