<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Domain\Shared\Format;
use App\Models\Sales\SalesInvoice;
use App\Models\Sales\SalesOrder;
use App\Models\Sales\SalesReturn;
use Illuminate\Contracts\View\View;

/**
 * The rows under the total of a printed sales order or sales invoice that has
 * points: what they take off, and what is left to pay; and of a sales return:
 * the points given back, and what is left as credit. Money received is left
 * out, as on every print, and so is the shop's balance. Composes the print
 * page, so the screen, the PDF, the mail and the portal all show the same.
 */
final class PointsOnPrint
{
    public function __construct(private readonly SpentPoints $spent, private readonly PointSettlements $settlements) {}

    public function compose(View $view): void
    {
        $document = $view->getData()['document'] ?? null;
        [$points, $amount] = match (true) {
            $document instanceof SalesOrder => $this->onOrder($document),
            $document instanceof SalesInvoice, $document instanceof SalesReturn => $this->settled($document),
            default => [0, 0],
        };
        if ($points <= 0) {
            return;
        }
        $total = (int) $document->getAttribute('total') - (int) $document->getAttribute('down_payment_total'); // the print's own Total
        $number = ['points' => Format::number($points)];
        [$less, $left] = $document instanceof SalesReturn
            ? [__('Points given back (:points)', $number), __('Left as credit')]
            : [__('Points (:points)', $number), __('Left to pay')];
        $view->with('underTotal', [
            ['label' => $less, 'amount' => '−'.Format::number($amount), 'strong' => false],
            ['label' => $left, 'amount' => Format::rupiah($total - $amount), 'strong' => true],
        ]);
    }

    /** @return array{0: int, 1: int} points and rupiah */
    private function onOrder(SalesOrder $order): array
    {
        $on = $this->spent->on([(int) $order->getKey()])[$order->getKey()];

        return [$on->points, $on->amount()];
    }

    /** @return array{0: int, 1: int} points and rupiah */
    private function settled(SalesInvoice|SalesReturn $document): array
    {
        $settlement = $this->settlements->of($document);

        return $settlement === null ? [0, 0] : [(int) $settlement->lines()->sum('points'), $settlement->amount];
    }
}
