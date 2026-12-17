<?php

declare(strict_types=1);

namespace App\Client\Seeders;

use App\Models\Company\PaymentTerm;
use Illuminate\Database\Seeder;

/**
 * Keuangan's longer terms beside the base's Net 30. Nothing longer: the debt
 * notice comes at 120 days and the freeze after 150, counted from delivery
 * like the term, so a longer term would freeze a customer before it is due.
 */
class PaymentTermSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['Net 60' => 60, 'Net 90' => 90] as $name => $days) {
            PaymentTerm::query()->firstOrCreate(['name' => $name], [
                'discount_percent' => 0,
                'discount_days' => 0,
                'due_days' => $days,
                'is_default' => false,
                'memo' => "Due {$days} days after the goods were delivered.",
                'is_active' => true,
            ]);
        }
    }
}
