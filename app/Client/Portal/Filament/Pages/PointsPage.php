<?php

declare(strict_types=1);

namespace App\Client\Portal\Filament\Pages;

use App\Client\Domain\Points\PointLedger;
use App\Client\Domain\Points\PointSettings;
use App\Client\Filament\Support\ShowsPointHistory;
use App\Client\Models\CustomerPointEntry;
use App\Client\Portal\Portal;
use App\Client\Portal\PortalActor;
use App\Domain\Shared\Format;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

/**
 * The shop's own points: the balance for every company, what it is worth and
 * what ends next, the history, and how points work under the Owner's settings
 * of today. It reads only; points are exchanged on a waiting order. The
 * history names staff who put points on an order, never why the Owner
 * corrected a balance.
 */
class PointsPage extends Page implements HasTable
{
    use InteractsWithTable;
    use ShowsPointHistory;

    protected string $view = 'client.portal.pages.points';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static ?string $slug = 'points';

    protected static ?int $navigationSort = 45;

    public static function canAccess(): bool
    {
        return app(PointSettings::class)->isOn();
    }

    public static function getNavigationLabel(): string
    {
        return __('Points');
    }

    public function getTitle(): string
    {
        return __('Points');
    }

    public function table(Table $table): Table
    {
        return $this->pointHistoryTable($table, __('Document'), pointsFirst: true)
            ->heading(__('History'))
            ->emptyStateDescription(__('You earn points when an invoice is paid in full by its due date.'));
    }

    /** @return list<string> how points work, in the words of the settings in force today */
    public function howItWorks(): array
    {
        $settings = app(PointSettings::class);
        [$terms, $since] = [$settings->on(today()), $settings->startedOn()];
        if ($terms === null || $since === null) {
            return [];
        }

        return array_values(array_filter([
            __('You earn 1 point for every :purchase of goods, before VAT, on an invoice dated :date or later and paid in full by its due date. A giro counts on the day it clears.', ['purchase' => Format::money((int) $terms->purchasePerPoint), 'date' => Format::date($since)]),
            __('The part of an invoice that points pay earns no points.'),
            __('1 point takes :value off what you pay. Open an order that waits for approval and type how many points to exchange.', ['value' => Format::money((int) $terms->valuePerPoint)]),
            __('Points leave your balance at once, and come back when the order is rejected or deleted.'),
            __('Points last :n months from the day you earn them. Those that end first are used first.', ['n' => Format::number($terms->months)]),
            match ($terms->returnPercent) {
                0 => null,
                100 => __('When you return goods in good condition, the points they earned are taken back.'),
                default => __('When you return goods in good condition, :percent% of the points they earned are taken back.', ['percent' => Format::number($terms->returnPercent)]),
            },
            __('Points that paid for goods you return come back to you as points.'),
        ]));
    }

    protected function pointsOf(): int
    {
        return (int) Portal::customer()->id;
    }

    protected function doneBy(CustomerPointEntry $entry): ?string
    {
        return match (true) {
            $entry->kind === PointLedger::CORRECTED, $entry->creator === null => null,
            $entry->creator->email === PortalActor::email() => __('Exchanged in the portal'),
            default => __('Exchanged by :name', ['name' => $entry->creator->name]),
        };
    }

    protected function withoutDocument(CustomerPointEntry $entry): ?string
    {
        return null;
    }
}
