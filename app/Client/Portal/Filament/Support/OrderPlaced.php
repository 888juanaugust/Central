<?php

declare(strict_types=1);

namespace App\Client\Portal\Filament\Support;

use App\Client\Domain\Points\PointSettings;
use App\Client\Domain\Points\PointWallet;
use App\Client\Portal\Filament\Resources\Orders\OrderResource;
use App\Domain\Shared\Format;
use App\Models\Sales\SalesOrder;
use Filament\Actions\Action;
use Filament\Notifications\Notification;

/** Tells the buyer that their order is placed and with marketing, and that points can go on it meanwhile when the shop has some. */
final class OrderPlaced
{
    public static function announce(SalesOrder $order): void
    {
        $points = app(PointSettings::class)->isOn() ? app(PointWallet::class)->of((int) $order->customer_id)->points : 0;
        $body = __('It is with your marketing for approval.');
        $notification = Notification::make()->title(__('Order :number placed', ['number' => $order->number]))->success()->persistent();
        if ($points > 0) {
            $body .= ' '.__('You have :points points. You may exchange them on this order until it is approved.', ['points' => Format::number($points)]);
            $notification->actions([Action::make('points')->label(__('Exchange points'))->url(OrderResource::getUrl('view', ['record' => $order]))]);
        }
        $notification->body($body)->send();
    }
}
