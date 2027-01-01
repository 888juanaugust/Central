<?php

declare(strict_types=1);

namespace App\Client\Portal\Filament\Widgets;

use App\Client\Domain\Points\PointSettings;
use App\Client\Domain\Points\PointWallet;
use App\Client\Portal\Filament\Pages\PointsPage;
use App\Client\Portal\Portal;
use App\Domain\Shared\Format;
use Filament\Widgets\Widget;

/** One line on the home: how many points the shop has, what they are worth, which end next, and the way to the Points page. */
class PointsLine extends Widget
{
    protected string $view = 'client.portal.widgets.points-line';

    protected static bool $isLazy = false;

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return PointsPage::canAccess();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $balance = app(PointWallet::class)->of((int) Portal::customer()->id);
        $next = $balance->lots[0]['expires_on'] ?? null;

        return [
            'points' => $balance->points,
            'says' => match (true) {
                $balance->points <= 0, $next === null => __('You earn points when an invoice is paid in full by its due date.'),
                default => __(':worth off your next order. :points points end on :date.', [
                    'worth' => Format::money($balance->worth(app(PointSettings::class)->on(today()))), 'points' => Format::number($balance->endingOn($next)), 'date' => Format::date($next),
                ]),
            },
            'url' => PointsPage::getUrl(),
        ];
    }
}
