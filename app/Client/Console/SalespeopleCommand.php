<?php

declare(strict_types=1);

namespace App\Client\Console;

use App\Client\Domain\Sales\SalesPeople;
use Illuminate\Console\Command;

/** Gives every Sales login its salesperson (Penjual) and every customer with a sales seat its salesperson; safe to run again. */
class SalespeopleCommand extends Command
{
    protected $signature = 'central:salespeople';

    protected $description = 'Link every Sales login to its salesperson and fill the customers\' salesperson from their sales seat';

    public function handle(SalesPeople $people): int
    {
        $done = $people->sync();
        $this->info(__(':linked login(s) linked to a salesperson; :customers customer(s) given their sales seat as salesperson.', $done));

        return self::SUCCESS;
    }
}
