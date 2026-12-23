<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Domain\Approval\ApprovalEngine;
use App\Domain\Shared\Format;
use App\Filament\Shell\Menu;
use App\Models\Approval\ApprovalRequest;
use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Lazy;
use Livewire\Component;

/**
 * The bell in the workspace's topbar: the documents waiting for the signed-in
 * user's approval, newest first, each opening as a tab. Only documents the user
 * may approve now and may open are listed. Refreshes every minute while
 * visible. Lazy: the topbar inside a workspace tab is hidden, so it never loads there.
 */
#[Lazy]
final class ApprovalsWaiting extends Component
{
    public const SHOWN = 10;

    /** @var array<class-string<Model>, Closure(Model, User): (array{screen: string, url: string}|null)> */
    private static array $routes = [];

    /**
     * Sends a waiting document of one model to another screen than its own: the
     * closure answers with the screen and the panel path for this user, or null
     * to leave the document where it is. A client calls this from its service
     * provider's boot(); a later call for the same model replaces the earlier.
     *
     * @param  class-string<Model>  $modelClass
     * @param  Closure(Model, User): (array{screen: string, url: string}|null)  $route
     */
    public static function routeUsing(string $modelClass, Closure $route): void
    {
        self::$routes[$modelClass] = $route;
    }

    /** Drops every route, so that one a test registers does not reach the next test. */
    public static function forgetRoutes(): void
    {
        self::$routes = [];
    }

    public function placeholder(): string
    {
        return '<div class="ae-approvals" aria-hidden="true"></div>';
    }

    public function render(): View
    {
        $user = auth()->user();
        $items = $user instanceof User ? self::itemsFor($user) : [];

        return view('livewire.approvals-waiting', [
            'items' => array_slice($items, 0, self::SHOWN),
            'count' => count($items),
        ]);
    }

    /**
     * @return list<array{title: string, detail: string, url: string, party: string, number: string, amount: int, at: CarbonInterface|null, screen: string}>
     */
    public static function itemsFor(User $user): array
    {
        $engine = app(ApprovalEngine::class);
        $items = [];
        $requests = ApprovalRequest::query()->where('status', ApprovalRequest::AWAITING)->whereNull('superseded_at')->with('approvable')->latest('id')->get();
        foreach ($requests as $request) {
            $document = $request->approvable;
            $type = $document !== null ? $engine->typeOf($document) : null;
            if ($type === null || ! $engine->canApprove($document, $user)) {
                continue;
            }
            $resource = Filament::getModelResource($document);
            if ($resource === null || ! $resource::hasPage('edit') || ! $resource::canEdit($document)) {
                continue;
            }
            $date = $document->getAttribute('trans_date');
            $amount = ApprovalEngine::amountOf($document);
            $route = isset(self::$routes[$document::class]) ? (self::$routes[$document::class])($document, $user) : null;
            $items[] = [
                'title' => trim($type->transactionType->getLabel().' '.$document->getAttribute('number')),
                'detail' => collect([$date !== null ? Format::date($date) : null, Format::money($amount)])->filter()->join(' · '),
                'url' => $route['url'] ?? Menu::path($resource::getUrl('edit', ['record' => $document])),
                'party' => self::partyOf($document),
                'number' => (string) $document->getAttribute('number'),
                'amount' => $amount,
                'at' => $request->created_at,
                'screen' => $route['screen'] ?? $resource::menuKey()->value,
            ];
        }

        return $items;
    }

    /** The name of the customer or vendor the document is with; empty for one with neither. */
    private static function partyOf(Model $document): string
    {
        foreach (['customer', 'vendor'] as $relation) {
            if ($document->isRelation($relation)) {
                // loadMissing, because lazy loading is refused once two documents of a type are listed.
                return (string) $document->loadMissing($relation)->getRelation($relation)?->getAttribute('name');
            }
        }

        return '';
    }
}
