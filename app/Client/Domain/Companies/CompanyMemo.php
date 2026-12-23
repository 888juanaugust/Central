<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use Filament\Facades\Filament;
use Filament\Notifications\Notification;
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

    private bool $stale = false;

    public function hydrate($memo): void
    {
        $made = $memo[self::MEMO] ?? null;
        $open = app(CompanyContext::class)->current()?->id;
        if ($made === null || $open === null || (int) $made === $open) {
            return;
        }
        $this->stale = true;
        Notification::make()->warning()->title(__('This page belonged to another company; it was reloaded.'))->send();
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
}
