<?php

declare(strict_types=1);

namespace App\Client\Modules;

use App\Client\Access\StaffDomain;
use App\Client\Console\DeliveryWatchCommand;
use App\Client\Console\ImportStaffCommand;
use App\Client\Console\ReshapeGroupsCommand;
use App\Client\Console\StaffDomainCommand;
use App\Client\Domain\Authorization\OwnersCall;
use App\Client\Domain\Orders\DeliveryWatch;
use App\Client\Domain\Orders\SeatApproval;
use App\Client\Domain\Pricing\BelowCost;
use App\Client\Domain\Pricing\DiscountNote;
use App\Client\Domain\Pricing\LineRepricing;
use App\Client\Domain\Stock\Reservations;
use App\Client\Domain\Stock\StockHint;
use App\Client\Filament\Pages\OrderApprovals;
use App\Client\Models\OrderDeliveryNotice;
use App\Client\Models\StockReservation;
use App\Client\Screens\CentralScreen;
use App\Client\Seeders\BranchSeeder;
use App\Client\Seeders\CentralGroupSeeder;
use App\Client\Seeders\DocumentSeriesSeeder;
use App\Client\Seeders\PreferenceSeeder;
use App\Domain\Access\BranchLimit;
use App\Domain\Access\Hak;
use App\Domain\Access\HakAkses;
use App\Domain\Access\MenuKey;
use App\Domain\Approval\ApprovalType;
use App\Domain\Company\CalendarFeed;
use App\Domain\Numbering\TransactionType;
use App\Filament\Shell\Menu;
use App\Filament\Support\PricedDocumentForm;
use App\Livewire\ApprovalsWaiting;
use App\Models\Approval\ApprovalRequest;
use App\Models\Inventory\Item;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use App\Models\Settings\AccessGroup;
use App\Models\User;
use App\Modules\BaseModule;
use App\Modules\ModuleContext;
use Carbon\CarbonImmutable;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Central's order flow on top of the base's sales module: branches as
 * cabang with codes in document numbers, the team per customer, approval by
 * the customer's marketing seat, the stock reservations ledger and the split
 * of an order across warehouses. Always on.
 */
final class OrdersModule extends BaseModule
{
    public static function key(): string
    {
        return 'central-orders';
    }

    public static function menuKeys(): array
    {
        return [CentralScreen::Teams, CentralScreen::OrderApprovals, CentralScreen::DeliveryWatch];
    }

    public static function morphMap(): array
    {
        return ['stock_reservation' => StockReservation::class, 'order_delivery_notice' => OrderDeliveryNotice::class];
    }

    public static function boot(ModuleContext $context): void
    {
        // The customer's marketing seat approves, the credit check runs, and the reservations ledger follows the decision.
        $context->approvals->register(SeatApproval::type());

        // A waiting order is decided on Order Approvals, which shows the free credit and the stock coverage: the bell
        // and the home send there whoever may open it, and leave anyone else on the order's own screen.
        ApprovalsWaiting::routeUsing(SalesOrder::class, fn (SalesOrder $order, User $user): ?array => OrderApprovals::moduleEnabled() && app(HakAkses::class)->allows($user, OrderApprovals::menuKey(), Hak::View)
            ? ['screen' => CentralScreen::OrderApprovals->value, 'url' => Menu::path(OrderApprovals::getUrl())]
            : null);

        // The engine lets whoever holds the approval right decide; the bell and the home list an order or an invoice
        // only for whoever Central's own rules let decide it: the same booleans the assertions throw on.
        ApprovalsWaiting::decidableUsing(SalesOrder::class, fn (SalesOrder $order, User $user): bool => SeatApproval::holdsSeat($order, $user) && SeatApproval::mayApproveBelowCost($order, $user));
        ApprovalsWaiting::decidableUsing(SalesInvoice::class, fn (SalesInvoice $invoice, User $user): bool => $context->app->make(OwnersCall::class)->mayApprove($invoice, $user));

        // Under a selling line as it is typed: a sale below cost, and stock short of what the line asks for.
        // An invoice whose below-cost line no approved order priced the same way waits for the Owner (an order
        // with one is the Owner's to approve, in SeatApproval).
        PricedDocumentForm::warnSellingLinesWith(function (Get $get) use ($context): ?string {
            $warnings = array_filter([$context->app->make(BelowCost::class)->warningFor($get), $context->app->make(StockHint::class)->warningFor($get)]);

            return $warnings === [] ? null : implode(' · ', $warnings);
        });
        // Under it, plainly, where the line's discount comes from: a customer rule may start at a quantity.
        PricedDocumentForm::noteSellingLinesWith(fn (Get $get): ?string => $context->app->make(DiscountNote::class)->noteFor($get));
        // A selling line is priced again on every unit change, and on a quantity change when a customer rule starts at a quantity.
        PricedDocumentForm::repriceSellingLinesWhen(fn (Item $item, Get $get, string $changed): bool => $context->app->make(LineRepricing::class)->when($item, $get, $changed));
        // A sales invoice is the Owner's to approve when someone else entered or last changed it and it sells below
        // cost with no approved order behind that price, or it is a revision (changed after its first save). Until
        // the Owner approves, it neither prints nor settles. A revision is asked for by whoever revised it, so the
        // Owner who entered the invoice may approve someone else's change.
        $context->approvals->register(new ApprovalType(
            model: SalesInvoice::class,
            transactionType: TransactionType::SalesInvoice,
            beforeApprove: function (SalesInvoice $invoice, User $approver) use ($context): void {
                $ownersCall = $context->app->make(OwnersCall::class);
                if ($ownersCall->mayApprove($invoice, $approver)) {
                    return;
                }
                if (in_array(OwnersCall::BELOW_COST, $ownersCall->reasons($invoice), true)) {
                    throw new RuntimeException(__(':number sells below cost; only the Owner approves a sale below cost.', ['number' => $invoice->number]));
                }
                throw new RuntimeException(__(':number was revised; only the Owner approves a revised invoice.', ['number' => $invoice->number]));
            },
            changed: function (SalesInvoice $invoice, ?ApprovalRequest $request): void {
                if ($request !== null && $request->isAwaiting() && $request->edited_by !== null && $request->decisions()->doesntExist()
                    && (int) $request->requested_by !== (int) $request->edited_by) {
                    $request->forceFill(['requested_by' => $request->edited_by])->save();
                }
            },
            requiredFor: fn (SalesInvoice $invoice): bool => $context->app->make(OwnersCall::class)->reasons($invoice) !== [],
        ));

        // A delivery consumes what its order lines held; goods held for other orders never leave; an unposted delivery gives the hold back.
        $context->postings->extend(fn ($posting, $builder) => $context->app->make(Reservations::class)->consume($posting, $builder));
        $context->postings->onUnpost(fn ($posting) => $context->app->make(Reservations::class)->unpost($posting));

        // The calendar shows the day an accepted order crosses the watch days while its goods have not all gone out.
        CalendarFeed::extend('delivery-watch', fn () => __('Delivery over :days days', ['days' => (int) config('orders.watch_days', 30)]), 'bg-(--ae-hue-orange-soft) text-(--ae-ink) dark:text-(--ae-hue-orange)',
            function (CarbonImmutable $from, CarbonImmutable $until, callable $add) use ($context): void {
                $user = auth()->user();
                if ($user !== null && ! app(HakAkses::class)->allows($user, MenuKey::SalesOrders, Hak::View)) {
                    return;
                }
                $watch = $context->app->make(DeliveryWatch::class);
                $days = $watch->days();
                $orders = BranchLimit::apply(SalesOrder::query()->with(['customer', 'lines']), $user)
                    ->where('approval_status', SalesOrder::APPROVED)->whereNotNull('approved_at')
                    ->whereIn('status', ['pending', 'partial'])
                    ->whereBetween(DB::raw('(approved_at::date)'), [$from->subDays($days)->toDateString(), $until->subDays($days)->toDateString()])
                    ->get();
                foreach ($orders as $order) {
                    $add(CarbonImmutable::parse($order->approved_at)->addDays($days)->toDateString(), 'delivery-watch', __('Not delivered: :number · :party', ['number' => $order->number, 'party' => $order->customer?->name ?? '']));
                }
            });

        // A group that is one of Central's roles may be renamed, never deleted: the team rules read it by its key.
        // Only an address on the company's mail domain holds an active staff login (STAFF_EMAIL_DOMAIN).
        User::saving(function (User $user): void {
            if (StaffDomain::refuses($user)) {
                throw ValidationException::withMessages(['data.email' => __('Only @:domain addresses can sign in to the ERP.', ['domain' => StaffDomain::domain()])]);
            }
        });

        AccessGroup::deleting(function (AccessGroup $group): void {
            if ($group->role_key !== null) {
                throw new RuntimeException(__(':name is one of Central\'s roles and cannot be deleted; rename it or empty it instead.', ['name' => $group->name]));
            }
        });
    }

    public static function commands(): array
    {
        return [ReshapeGroupsCommand::class, DeliveryWatchCommand::class, ImportStaffCommand::class, StaffDomainCommand::class];
    }

    public static function defaultSeeders(): array
    {
        return [BranchSeeder::class, DocumentSeriesSeeder::class, CentralGroupSeeder::class, PreferenceSeeder::class];
    }

    public static function schedule(Schedule $schedule): void
    {
        $schedule->command('central:delivery-watch')->dailyAt('06:30')->withoutOverlapping()->onOneServer();
    }
}
