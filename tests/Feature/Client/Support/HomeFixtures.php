<?php

namespace Tests\Feature\Client\Support;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Claims\ExpenseClaims;
use App\Client\Domain\Claims\ReturnClaims;
use App\Client\Domain\Claims\SettlementClaims;
use App\Client\Domain\Warehouse\WarehouseBinder;
use App\Client\Models\ExpenseClaim;
use App\Client\Models\ReturnClaim;
use App\Client\Models\SettlementClaim;
use App\Filament\Shell\Waiting\WaitingRegistry;
use App\Filament\Shell\Waiting\WaitingRow;
use App\Models\Sales\Customer;
use App\Models\User;

/**
 * What the home's tests share, on top of OrderFlow: what waits for a user, and claims
 * filed through their own services. A settlement or return claim is filed on a new
 * invoice, so the Jakarta warehouse needs stock first.
 */
trait HomeFixtures
{
    /** A Warehouse account bound to the Jakarta warehouse, as the Owner binds one. */
    protected function warehouseUser(): User
    {
        $user = $this->member(CentralGroups::WAREHOUSE, [$this->jakarta]);
        app(WarehouseBinder::class)->bind($this->gudangJakarta, $user, $this->owner);

        return $user;
    }

    /** A Marketing member who holds no customer's seat: the base lets them approve, Central's seat does not. */
    protected function secondMarketing(): User
    {
        return $this->member(CentralGroups::MARKETING, [$this->jakarta, $this->surabaya]);
    }

    /** @return list<string> */
    protected function sectionKeys(User $user): array
    {
        $this->actingAs($user);

        return array_column(app(WaitingRegistry::class)->sectionsFor($user), 'key');
    }

    /** @return list<WaitingRow> */
    protected function rows(User $user, string $key): array
    {
        $this->actingAs($user);

        return array_column(app(WaitingRegistry::class)->sectionsFor($user), 'rows', 'key')[$key] ?? [];
    }

    /**
     * The rows of a block under the tabs, empty when the user is shown none.
     *
     * @return list<WaitingRow>
     */
    protected function watchRows(User $user, string $key): array
    {
        $this->actingAs($user);

        return array_column(app(WaitingRegistry::class)->watchesFor($user), 'rows', 'key')[$key] ?? [];
    }

    protected function settlementClaimFiledBy(User $filer, int $amount = 50_000): SettlementClaim
    {
        $invoice = $this->invoice(1, 100_000);
        $this->actingAs($filer);

        return app(SettlementClaims::class)->file($invoice, $amount, 'Transfer BCA, slip on file', $filer);
    }

    /** Only the Sales group files expenses; without a customer it is road costs. */
    protected function expenseClaimFiledBy(User $sales, ?Customer $customer = null, int $amount = 75_000): ExpenseClaim
    {
        $this->actingAs($sales);

        return app(ExpenseClaims::class)->file($sales, $customer, today()->toDateString(), $amount, 'Ojek to the shop');
    }

    protected function returnClaimFiledBy(User $filer): ReturnClaim
    {
        $invoice = $this->invoice(1, 100_000);
        $this->actingAs($filer);

        return app(ReturnClaims::class)->file($invoice, $this->gudangJakarta, [['sales_invoice_line_id' => $invoice->lines()->first()->id, 'quantity' => 1]], 'Wrong type for the car', $filer);
    }
}
