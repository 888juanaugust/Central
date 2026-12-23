<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Http\Exceptions\HttpResponseException;
use Livewire\ComponentHook;

/**
 * One company at a time per browser: every Livewire component remembers the
 * company it was made in, and a request from a page of another company (a tab
 * left open across "Switch company") runs nothing and reloads into the open
 * company, so its save can never land in the other company's books.
 */
final class CompanyMemo extends ComponentHook
{
    public const MEMO = 'centralCompany';

    /** The query flag of the reload: the workspace it opens says why (OpenCompany). */
    public const RELOADED = 'company-reloaded';

    /**
     * Before any component of the request is hydrated (its records loaded, its typed values applied
     * in the open company): a request carrying a page of another company is answered with a reload
     * of the panel for each of its components, and nothing of it runs. Listens to Livewire's
     * `request` event; the open company is already the session's (OpenCompany in the `web` group).
     *
     * @param  array<int, array{snapshot: string}>  $components
     */
    public static function refuseStale(array $components): void
    {
        $open = app(CompanyContext::class)->current()?->id;
        if ($open === null) {
            return;
        }
        $stale = false;
        foreach ($components as $component) {
            $made = json_decode($component['snapshot'], true)['memo'][self::MEMO] ?? null;
            $stale = $stale || ($made !== null && (int) $made !== $open);
        }
        if (! $stale) {
            return;
        }
        // The notice travels in the address: a tab of the workspace reloads the whole workspace there,
        // and a notice flashed now would be shown, and spent, inside the tab first.
        $to = (Filament::getPanel('admin')->getUrl() ?? url('/admin')).'?'.self::RELOADED.'=1';
        throw new HttpResponseException(response()->json([
            'components' => array_map(fn (array $component): array => [
                'snapshot' => $component['snapshot'],
                'effects' => ['redirect' => $to, 'returns' => []],
            ], array_values($components)),
            'assets' => [],
        ]));
    }

    private bool $stale = false;

    public function hydrate($memo): void
    {
        $made = $memo[self::MEMO] ?? null;
        $open = app(CompanyContext::class)->current()?->id;
        if ($made === null || $open === null || (int) $made === $open) {
            return;
        }
        $this->stale = true;
        self::notifyReloaded();
        $this->component->redirect(Filament::getCurrentPanel()?->getUrl() ?? url('/'), navigate: false);
    }

    public function call($method, $params, $returnEarly, $metadata, $componentContext): void
    {
        if ($this->stale) {
            $returnEarly();
        }
    }

    public function dehydrate($context): void
    {
        $open = app(CompanyContext::class)->current()?->id;
        if ($open !== null && ! $this->stale) {
            $context->addMemo(self::MEMO, $open);
        }
    }

    public static function notifyReloaded(): void
    {
        Notification::make()->warning()->title(__('This page belonged to another company; it was reloaded.'))->send();
    }
}
