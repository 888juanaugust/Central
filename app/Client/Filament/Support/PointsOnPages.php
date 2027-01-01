<?php

declare(strict_types=1);

namespace App\Client\Filament\Support;

use App\Client\Domain\Points\PointSettlements;
use App\Client\Filament\Livewire\OrderPointsStrip;
use App\Client\Models\PointSettlementLine;
use App\Client\Screens\CentralScreen;
use App\Domain\Access\HakAkses;
use App\Domain\Approval\ApprovalEngine;
use App\Domain\Posting\PostingService;
use App\Domain\Shared\Format;
use App\Filament\Resources\Sales\SalesInvoices\Pages\EditSalesInvoice;
use App\Filament\Resources\Sales\SalesOrders\Pages\EditSalesOrder;
use App\Filament\Resources\Sales\SalesOrders\SalesOrderResource;
use App\Models\Approval\ApprovalRequest;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;

/** Puts the customer's points under the form of a sales order and of a sales invoice, without touching either page. */
final class PointsOnPages
{
    public static function register(): void
    {
        FilamentView::registerRenderHook(PanelsRenderHook::PAGE_FOOTER_WIDGETS_BEFORE, fn (): View|string => self::underOrder(), scopes: EditSalesOrder::class);
        FilamentView::registerRenderHook(PanelsRenderHook::PAGE_FOOTER_WIDGETS_BEFORE, fn (): View|string => self::underInvoice(), scopes: EditSalesInvoice::class);
    }

    /**
     * What points take off a document: its total, the points, what was paid otherwise when there is any, and what is left.
     *
     * @return list<array{0: string, 1: string}>
     */
    public static function left(string $totalLabel, int $total, int $points, int $amount, string $leftLabel, int $otherwise = 0): array
    {
        $less = fn (int $amount): string => ($amount > 0 ? '−' : '').Format::number($amount);

        return [
            [$totalLabel, Format::number($total)],
            [__('Points (:points)', ['points' => Format::number($points)]), $less($amount)],
            ...($otherwise > 0 ? [[__('Other payments'), $less($otherwise)]] : []),
            [$leftLabel, Format::money($total - $amount - $otherwise)],
        ];
    }

    private static function underOrder(): View|string
    {
        $page = Livewire::current();
        $order = $page instanceof EditSalesOrder ? OrderPointsStrip::order((int) $page->getRecord()->getKey()) : null;

        // Another key is another strip: it reads the order again once the order is saved or decided.
        return $order === null ? '' : view('client.points.order', ['order' => $order, 'key' => implode('-', ['order-points', $order->id, $order->updated_at?->getTimestamp(), $order->approval_status, $order->total])]);
    }

    private static function underInvoice(): View|string
    {
        $page = Livewire::current();
        $invoice = $page instanceof EditSalesInvoice && HakAkses::can(CentralScreen::CustomerPoints) ? SalesInvoice::query()->find($page->getRecord()->getKey()) : null;
        $on = $invoice === null ? null : self::onInvoice($invoice);

        return $on === null ? '' : view('client.points.invoice', $on + [
            'rejected' => app(ApprovalEngine::class)->status($invoice) === ApprovalRequest::REJECTED,
            'orders' => new HtmlString($on['lines']->map(fn (PointSettlementLine $line): string => self::named($line->order))->unique()->implode(', ')),
        ]);
    }

    /**
     * What points pay of an invoice, for staff and for the shop alike; null when they pay none of it.
     *
     * @param  string|null  $leftLabel  what the last row is called while they do not pay it yet; staff read there that it waits for an approval
     * @return array{pays: bool, points: int, amount: int, lines: Collection<int, PointSettlementLine>, rows: list<array{0: string, 1: string}>}|null
     */
    public static function onInvoice(SalesInvoice $invoice, ?string $leftLabel = null): ?array
    {
        $settlement = app(PointSettlements::class)->of($invoice);
        if ($settlement === null) {
            return null;
        }
        $lines = $settlement->lines()->with('order')->get();
        $points = (int) $lines->sum('points');
        $pays = app(PostingService::class)->activePosting($settlement) !== null;
        $open = $invoice->balance() - ($pays ? 0 : $settlement->amount);

        return [
            'pays' => $pays, 'points' => $points, 'amount' => $settlement->amount, 'lines' => $lines,
            'rows' => self::left(__('Invoice total'), $invoice->total, $points, $settlement->amount, $pays ? __('Invoice balance') : $leftLabel ?? __('Invoice balance once approved'), $invoice->total - $settlement->amount - $open),
        ];
    }

    /** The order's number, a link for someone who may open it. */
    private static function named(?SalesOrder $order): string
    {
        $opens = $order !== null && SalesOrderResource::canEdit($order) && SalesOrderResource::getEloquentQuery()->whereKey($order->getKey())->exists();

        return $opens ? '<a href="'.e(SalesOrderResource::getUrl('edit', ['record' => $order])).'">'.e($order->number).'</a>' : e((string) $order?->number);
    }
}
