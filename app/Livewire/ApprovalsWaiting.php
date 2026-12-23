<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Domain\Approval\ApprovalEngine;
use App\Domain\Shared\Format;
use App\Filament\Shell\Menu;
use App\Filament\Shell\SignedInAs;
use App\Filament\Support\ErpResource;
use App\Models\Approval\ApprovalRequest;
use App\Models\CashBank\BankTransfer;
use App\Models\CashBank\CashPayment;
use App\Models\CashBank\CashReceipt;
use App\Models\GeneralLedger\ExpenseAccrual;
use App\Models\GeneralLedger\JournalVoucher;
use App\Models\Purchasing\PurchaseInvoice;
use App\Models\Purchasing\PurchaseOrder;
use App\Models\Purchasing\PurchasePayment;
use App\Models\Purchasing\PurchaseRequisition;
use App\Models\Purchasing\PurchaseReturn;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use App\Models\Sales\SalesQuotation;
use App\Models\Sales\SalesReturn;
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
 * may approve now and whose own screen lists them for the user are shown.
 * Refreshes every minute while visible. Lazy: the topbar inside a workspace tab
 * is hidden, so it never loads there.
 *
 * A client hooks in by model class: routeUsing() sends a document to another
 * screen, and decidableUsing() adds the client's rule on who may decide it,
 * for where the approval engine's approvers are wider than the client's.
 */
#[Lazy]
final class ApprovalsWaiting extends Component
{
    public const SHOWN = 10;

    /**
     * The column each type of document shows as its figure on its own screen, to
     * whoever may open it. A type that is not here shows no money on the bell or
     * on the home: a goods receipt's total is what the goods cost and a delivery
     * carries a selling total, and neither screen shows it; a stock adjustment,
     * a transfer, a stock count and a vendor claim have no total. A new type
     * that waits for approval shows none until it is added here.
     */
    private const SHOWN_AMOUNTS = [
        SalesQuotation::class => 'total',
        SalesOrder::class => 'total',
        SalesInvoice::class => 'total',
        SalesReturn::class => 'total',
        PurchaseRequisition::class => 'estimated_total',
        PurchaseOrder::class => 'total',
        PurchaseInvoice::class => 'total',
        PurchaseReturn::class => 'total',
        PurchasePayment::class => 'amount',
        CashPayment::class => 'amount',
        CashReceipt::class => 'amount',
        BankTransfer::class => 'amount',
        JournalVoucher::class => 'total',
        ExpenseAccrual::class => 'total',
    ];

    /** @var array<class-string<Model>, Closure(Model, User): (array{screen: string, url: string}|null)> */
    private static array $routes = [];

    /** @var array<class-string<Model>, Closure(Model, User): bool> */
    private static array $deciders = [];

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

    /**
     * Narrows who a waiting document of one model waits for: after the engine
     * allows the user, the closure may still answer false, and the document is
     * then not listed. It only shapes the list; the approval type's own
     * assertions are what refuse an approval. A later call for the same model
     * replaces the earlier.
     *
     * @param  class-string<Model>  $modelClass
     * @param  Closure(Model, User): bool  $decides
     */
    public static function decidableUsing(string $modelClass, Closure $decides): void
    {
        self::$deciders[$modelClass] = $decides;
    }

    /** Drops every route and rule, so that one a test registers does not reach the next test. */
    public static function forgetRoutes(): void
    {
        self::$routes = [];
        self::$deciders = [];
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
     * What waits for this user. Read with them signed in, as the screens' rights and queries go by the sign-in.
     *
     * @return list<array{title: string, detail: string, url: string, party: string, number: string, amount: int|null, at: CarbonInterface|null, screen: string}>
     */
    public static function itemsFor(User $user): array
    {
        return SignedInAs::run($user, function () use ($user): array {
            $items = [];
            foreach (self::openable(self::approvable($user)) as [$request, $document, $resource]) {
                // Asked last: a client's rule may cost queries, so only for a document the user would otherwise get.
                if (isset(self::$deciders[$document::class]) && ! (self::$deciders[$document::class])($document, $user)) {
                    continue;
                }
                $items[] = self::item($request, $document, $resource, $user);
            }

            return $items;
        });
    }

    /**
     * The waiting documents the engine lets the user approve and whose screen's right they hold, newest first.
     *
     * @return list<array{ApprovalRequest, Model, class-string<ErpResource>}>
     */
    private static function approvable(User $user): array
    {
        $engine = app(ApprovalEngine::class);
        $waiting = [];
        $requests = ApprovalRequest::query()->where('status', ApprovalRequest::AWAITING)->whereNull('superseded_at')->with('approvable')->latest('id')->get();
        foreach ($requests as $request) {
            $document = $request->approvable;
            if ($document === null || $engine->typeOf($document) === null || ! $engine->canApprove($document, $user)) {
                continue;
            }
            $resource = Filament::getModelResource($document);
            if ($resource === null || ! $resource::hasPage('edit') || ! $resource::canEdit($document)) {
                continue;
            }
            $waiting[] = [$request, $document, $resource];
        }

        return $waiting;
    }

    /**
     * Only the documents their own screen lists for the signed-in user. The rights say nothing about one record: the
     * limits (the user's branches, and whatever else a screen adds) are in the screen's query, asked once per screen.
     *
     * @param  list<array{ApprovalRequest, Model, class-string<ErpResource>}>  $waiting
     * @return list<array{ApprovalRequest, Model, class-string<ErpResource>}>
     */
    private static function openable(array $waiting): array
    {
        $ids = [];
        foreach ($waiting as [, $document, $resource]) {
            $ids[$resource][] = $document->getKey();
        }
        $listed = [];
        foreach ($ids as $resource => $keys) {
            $query = $resource::getEloquentQuery()->whereKey($keys);
            $listed[$resource] = $query->pluck($query->getModel()->getQualifiedKeyName())->flip();
        }

        return array_values(array_filter($waiting, fn (array $entry): bool => $listed[$entry[2]]->has($entry[1]->getKey())));
    }

    /**
     * @param  class-string<ErpResource>  $resource
     * @return array{title: string, detail: string, url: string, party: string, number: string, amount: int|null, at: CarbonInterface|null, screen: string}
     */
    private static function item(ApprovalRequest $request, Model $document, string $resource, User $user): array
    {
        $type = app(ApprovalEngine::class)->typeOf($document);
        $date = $document->getAttribute('trans_date');
        $amount = self::shownAmount($document);
        $route = isset(self::$routes[$document::class]) ? (self::$routes[$document::class])($document, $user) : null;

        return [
            'title' => trim($type->transactionType->getLabel().' '.$document->getAttribute('number')),
            'detail' => collect([$date !== null ? Format::date($date) : null, $amount !== null ? Format::money($amount) : null])->filter()->join(' · '),
            'url' => $route['url'] ?? Menu::path($resource::getUrl('edit', ['record' => $document])),
            'party' => self::partyOf($document),
            'number' => (string) $document->getAttribute('number'),
            'amount' => $amount,
            'at' => $request->created_at,
            'screen' => $route['screen'] ?? $resource::menuKey()->value,
        ];
    }

    /** The figure the document's own screen shows, or null. Not the amount approval rules go by (ApprovalEngine::amountOf). */
    private static function shownAmount(Model $document): ?int
    {
        $column = self::SHOWN_AMOUNTS[$document::class] ?? null;
        $amount = $column === null ? null : $document->getAttribute($column);

        return $amount === null ? null : (int) $amount;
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
