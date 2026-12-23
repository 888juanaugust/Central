<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Filament\Shell\Waiting\WaitingRegistry;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/**
 * "Waiting for you", the home's right column: one tab per section that holds something
 * for the user, the chosen section's first rows, and each watch as a block under them.
 * It loads after the page and refreshes when the dashboard tab comes back into view, at
 * most once a minute (its view decides); it never polls. Every render asks the registry
 * once and tells the browser how much waits per screen, for the counts on the tiles.
 */
#[Lazy]
final class WaitingColumn extends Component
{
    /** The key of the section in view; empty before anything waited. */
    public string $section = '';

    public function select(string $key): void
    {
        $this->section = $key;
    }

    public function placeholder(): View
    {
        return view('livewire.waiting-column-placeholder');
    }

    public function render(): View
    {
        $user = auth()->user();
        $waiting = $user instanceof User
            ? app(WaitingRegistry::class)->read($user)
            : ['sections' => [], 'watches' => [], 'total' => 0, 'counts' => []];

        // A section that is gone gives way to the first. The one in view is kept by its key, so
        // that another filling up before it does not change what the user is looking at.
        $selected = collect($waiting['sections'])->firstWhere('key', $this->section) ?? $waiting['sections'][0] ?? null;
        $this->section = $selected['key'] ?? $this->section;

        $this->dispatch('ae-counts', counts: $waiting['counts']);

        return view('livewire.waiting-column', [
            'sections' => $waiting['sections'],
            'watches' => $waiting['watches'],
            'total' => $waiting['total'],
            'selected' => $selected,
        ]);
    }
}
