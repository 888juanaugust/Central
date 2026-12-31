<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Client\Domain\Companies\CompanyContext;
use Tests\Feature\Client\Support\PointsFlow;
use Tests\TestCase;

/** The settings are one set for every company: a change made in one reaches the invoices of the others. */
final class EarningInAnotherCompanyTest extends TestCase
{
    use PointsFlow;

    public function test_a_change_made_in_one_company_reaches_the_invoices_of_another(): void
    {
        $this->openCompany('other');
        $this->preparePointsFlow();
        $this->pointsOn();
        $this->pay($this->billed(), '2026-10-17');
        $this->assertSame(15, $this->points());

        $open = $this->openCompany('test');
        $this->pointsOn(300_000, from: '2026-10-17');

        $this->assertSame(5, $this->points(), 'one balance, whichever company is open');
        $this->assertTrue($this->app->make(CompanyContext::class)->current()->is($open), 'back in the company that was open');
    }
}
