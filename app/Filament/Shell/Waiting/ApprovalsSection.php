<?php

declare(strict_types=1);

namespace App\Filament\Shell\Waiting;

use App\Livewire\ApprovalsWaiting;
use App\Models\User;

/** The documents waiting for the user's approval: the bell's own list, so the two never disagree. */
final class ApprovalsSection extends ListedSection
{
    public function key(): string
    {
        return 'approvals';
    }

    public function label(): string
    {
        return __('Approvals');
    }

    protected function all(User $user): array
    {
        return array_map(fn (array $item): WaitingRow => new WaitingRow(
            party: $item['party'],
            number: $item['number'],
            amount: $item['amount'],
            at: $item['at'],
            url: $item['url'],
            screen: $item['screen'],
        ), ApprovalsWaiting::itemsFor($user));
    }
}
