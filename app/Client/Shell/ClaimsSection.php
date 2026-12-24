<?php

declare(strict_types=1);

namespace App\Client\Shell;

use App\Client\Domain\Claims\ClaimStatus;
use App\Client\Domain\Claims\TwoKeys;
use App\Client\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Client\Filament\Resources\ReturnClaims\ReturnClaimResource;
use App\Client\Filament\Resources\SettlementClaims\SettlementClaimResource;
use App\Client\Models\Claim;
use App\Client\Models\ExpenseClaim;
use App\Client\Models\ReturnClaim;
use App\Client\Models\SettlementClaim;
use App\Client\Screens\CentralScreen;
use App\Filament\Shell\Menu;
use App\Filament\Shell\Waiting\ListedSection;
use App\Filament\Shell\Waiting\WaitingRow;
use App\Filament\Support\ErpResource;
use App\Models\User;

/** The filed claims the user may verify (two keys: never their own), the three kinds together, newest first. */
final class ClaimsSection extends ListedSection
{
    /**
     * Each kind of claim: its model, its screen, its resource, what its number and party
     * are read from, and whether its screen shows an amount (a return claim has none).
     *
     * @var list<array{class-string<Claim>, CentralScreen, class-string<ErpResource>, list<string>, bool}>
     */
    private const KINDS = [
        [SettlementClaim::class, CentralScreen::SettlementClaims, SettlementClaimResource::class, ['customer', 'invoice', 'filedBy'], true],
        [ExpenseClaim::class, CentralScreen::ExpenseClaims, ExpenseClaimResource::class, ['customer', 'salesUser', 'filedBy'], true],
        [ReturnClaim::class, CentralScreen::ReturnClaims, ReturnClaimResource::class, ['customer', 'invoice', 'filedBy'], false],
    ];

    public function key(): string
    {
        return 'claims';
    }

    public function label(): string
    {
        return __('Claims to verify');
    }

    protected function all(User $user): array
    {
        $twoKeys = app(TwoKeys::class);
        $rows = [];
        foreach (self::KINDS as [$model, $screen, $resource, $with, $hasAmount]) {
            $claims = $model::query()->with($with)->visibleTo($user)->where('status', ClaimStatus::FILED)->latest()->latest('id')->get();
            foreach ($claims as $claim) {
                if (! $twoKeys->mayDecide($claim, $user, $screen)) {
                    continue;
                }
                $rows[] = new WaitingRow(
                    party: $claim->customer?->name ?? $claim->filedBy?->name ?? '',
                    number: self::number($claim),
                    amount: $hasAmount ? (int) $claim->amount : null,
                    at: $claim->created_at,
                    url: self::url($resource, $claim),
                    screen: $screen->value,
                );
            }
        }
        usort($rows, fn (WaitingRow $a, WaitingRow $b): int => $b->at <=> $a->at);

        return $rows;
    }

    /** The invoice a settlement or return claim is about, else the claim's own id: the party holds the name. */
    private static function number(Claim $claim): string
    {
        $invoice = $claim instanceof ExpenseClaim ? null : $claim->invoice?->number;

        return $invoice ?? '#'.$claim->getKey();
    }

    /**
     * The claim's own page in its resource, else the list.
     *
     * @param  class-string<ErpResource>  $resource
     */
    private static function url(string $resource, Claim $claim): string
    {
        foreach (['edit', 'view'] as $page) {
            if ($resource::hasPage($page)) {
                return Menu::path($resource::getUrl($page, ['record' => $claim]));
            }
        }

        return Menu::path($resource::getUrl('index'));
    }
}
