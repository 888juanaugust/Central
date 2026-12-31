<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Client\Domain\Companies\CompanyContext;
use App\Client\Models\CustomerPointEntry;
use App\Domain\Audit\Auditor;
use App\Domain\Shared\Format;
use App\Models\Sales\Customer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/** Points added or removed by hand: the Owner's alone, always with a reason, and never more removed than there are. */
final class PointCorrections
{
    public function __construct(
        private readonly PointLedger $ledger,
        private readonly PointWallet $wallet,
        private readonly PointSettings $settings,
        private readonly CompanyContext $companies,
    ) {}

    public function make(Customer $customer, int $points, string $reason, User $by): CustomerPointEntry
    {
        if (! $by->isAdministrator()) {
            throw new RuntimeException(__('Only an administrator corrects a customer\'s points.'));
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException(__('Give the reason of the correction.'));
        }
        if ($points === 0) {
            throw new RuntimeException(__('A correction of zero points changes nothing.'));
        }
        $today = CarbonImmutable::today();
        $terms = $this->settings->on($today) ?? throw new RuntimeException(__('Fill in the points settings first.'));

        return DB::transaction(function () use ($customer, $points, $reason, $by, $today, $terms): CustomerPointEntry {
            $id = (int) $customer->getKey();
            $this->ledger->lock($id);
            $balance = $this->wallet->of($id, $today)->points;
            if ($points < 0 && $balance + $points < 0) {
                throw new RuntimeException(__('The customer has :balance points: no more than that can be removed.', ['balance' => Format::number($balance)]));
            }
            $entry = $this->ledger->write(new PointRow(
                customerId: $id,
                companyId: (int) $this->companies->current()?->id,
                kind: PointLedger::CORRECTED,
                points: $points,
                on: $today,
                lot: 'correction:'.Str::uuid(),
                expiresOn: $points > 0 ? $today->addMonthsNoOverflow($terms->months) : null,
                reason: Str::limit($reason, 255, ''),
            ), $by);
            Auditor::log('points_corrected', $customer, $customer->number, ['before' => ['points' => $balance], 'after' => ['points' => $balance + $points], 'reason' => $reason], userId: (int) $by->getKey());

            return $entry;
        });
    }
}
