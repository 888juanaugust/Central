<?php

declare(strict_types=1);

namespace App\Client\Filament\Livewire;

use App\Client\Domain\Points\OrderPoints;
use App\Client\Domain\Points\PointSettings;
use App\Client\Domain\Points\PointWallet;
use App\Client\Filament\Support\PointsOnPages;
use App\Domain\Shared\Format;
use App\Domain\Shared\PlainError;
use App\Models\Sales\SalesOrder;
use Filament\Notifications\Notification;
use Livewire\Attributes\Locked;
use Livewire\Component;
use RuntimeException;

/**
 * The customer's points under a sales order: what the shop has, how many are
 * on the order, and what they leave to pay. While the order waits for its
 * approval, whoever may change them types the number here. The amount is
 * worked out on the server. Staff have it on their order page, the shop on
 * its own in the portal: each finds the order and stores the number its way.
 */
abstract class PointsField extends Component
{
    #[Locked]
    public int $orderId;

    /** The number as it stands in the field, grouped the way Preferences say. */
    public ?string $points = null;

    /** Whether someone typed since the order was read: until then the amount is the one that stands. */
    #[Locked]
    public bool $typed = false;

    /** The order, when whoever is signed in may read it and its points, and there is something to say about them. */
    abstract public static function order(int $id): ?SalesOrder;

    /** The order of this field, or the answer to someone who may not read it. */
    abstract protected function current(): SalesOrder;

    /** Why whoever is signed in cannot change the points now, or cannot make them this number. */
    abstract protected function refusal(SalesOrder $order, ?int $points = null): ?string;

    abstract protected function store(SalesOrder $order, int $points): void;

    public function mount(int $orderId): void
    {
        $this->orderId = $orderId;
        $this->read($this->current());
    }

    public function updatedPoints(): void
    {
        $this->typed = true;
        $this->check($this->current());
    }

    /** Makes the points on the order the number in the field. */
    public function exchange(): void
    {
        $order = $this->current();
        $because = $this->refusal($order);
        if ($because !== null) {
            Notification::make()->title(__('Cannot change the points'))->body($because)->danger()->persistent()->send();

            return;
        }
        $points = $this->check($order);
        if ($points === null) {
            return;
        }
        if ($points === 0 && app(OrderPoints::class)->of($order)->points === 0) {
            $this->addError('points', __('Enter how many points to exchange.'));

            return;
        }
        try {
            $this->store($order, $points);
        } catch (RuntimeException $e) {
            $this->addError('points', PlainError::text($e));

            return;
        }
        $this->read($order);
        Notification::make()->success()->title($points === 0
            ? __('No points on :number any more', ['number' => $order->number])
            : __(':points points exchanged on :number', ['points' => Format::number($points), 'number' => $order->number]))->send();
    }

    /** @return array{balance: int, on: int, worth: ?int, earlier: ?int, most: int, because: ?string, open: bool, rows: list<array{0: string, 1: string}>} */
    protected function figures(SalesOrder $order): array
    {
        $service = app(OrderPoints::class);
        $on = $service->of($order);
        $because = $this->refusal($order);
        $worth = $service->worth($order);
        $balance = app(PointWallet::class)->of((int) $order->customer_id)->points;
        $typed = $because === null && $this->typed && $this->getErrorBag()->isEmpty() ? $this->number() : null;

        return [
            'balance' => $balance,
            'on' => $on->points,
            'worth' => $because === null ? $worth : $on->value ?? $worth,
            'earlier' => $because === null && $on->points > 0 && $on->value !== $worth ? $on->value : null,
            'most' => $because === null ? $service->most($order) : 0,
            'because' => $order->isApproved() && $on->points > 0 ? __('The order is approved, so its points can no longer be changed.') : $because,
            'open' => $because === null && ($balance > 0 || $on->points > 0),
            'rows' => PointsOnPages::left(__('Order total'), (int) $order->total, $typed ?? $on->points, $typed === null ? $on->amount() : $typed * (int) $worth, __('Left to pay')),
        ];
    }

    /** Whether points are on, or the order has some of them from before they were switched off. */
    protected static function hasPoints(SalesOrder $order): bool
    {
        return app(PointSettings::class)->isOn() || app(OrderPoints::class)->of($order)->points > 0;
    }

    private function read(SalesOrder $order): void
    {
        $on = app(OrderPoints::class)->of($order)->points;
        $this->points = $on === 0 ? null : Format::number($on);
        $this->typed = false;
        $this->resetErrorBag();
    }

    /** The number in the field when the order can take it; otherwise the reason stands under the field. */
    private function check(SalesOrder $order): ?int
    {
        $this->resetErrorBag();
        $points = $this->number();
        $because = $points === null ? __('Enter a whole number.') : $this->refusal($order, $points);
        if ($because !== null) {
            $this->addError('points', $because);
        }

        return $because === null ? $points : null;
    }

    /** What was typed, its grouping taken off; an empty field is none, null is not a whole number. */
    private function number(): ?int
    {
        $typed = str_replace(Format::thousandsSeparator(), '', trim((string) $this->points));

        return $typed === '' ? 0 : (preg_match('/^\d{1,12}$/', $typed) === 1 ? (int) $typed : null);
    }
}
