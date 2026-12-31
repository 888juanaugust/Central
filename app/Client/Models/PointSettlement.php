<?php

declare(strict_types=1);

namespace App\Client\Models;

use App\Client\Domain\Points\PointSettlements;
use App\Domain\Documents\Accounts;
use App\Domain\Posting\Contracts\Postable;
use App\Domain\Posting\PostingBuilder;
use App\Domain\Posting\PostsToLedger;
use App\Models\Sales\Customer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What customer points pay of one invoice, or what one return gives back of
 * it. It stands beside its document and nobody edits it: PointSettlements
 * makes it from the document. It takes the amount off what the customer owes,
 * as a discount; of a return it puts it back.
 *
 * @property int $id
 * @property string $source_type
 * @property int $source_id
 * @property string $number
 * @property int $customer_id
 * @property ?int $branch_id
 * @property CarbonImmutable $trans_date
 * @property int $amount
 */
class PointSettlement extends Model implements Postable
{
    use PostsToLedger;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['source_id' => 'integer', 'customer_id' => 'integer', 'branch_id' => 'integer', 'trans_date' => 'immutable_date', 'amount' => 'integer'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PointSettlementLine::class)->orderBy('id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function postingDescription(): ?string
    {
        return "Customer points on {$this->number}";
    }

    public function buildPostings(PostingBuilder $builder): void
    {
        $amount = $this->source_type === 'sales_return' ? -$this->amount : $this->amount;
        $builder->signed((int) PointSettlements::discountAccount()->id, $amount, $this->postingDescription());
        $builder->signed(Accounts::receivable($this->customer), -$amount, $this->postingDescription());
        $builder->allocate(['receivable_type' => $this->source_type, 'receivable_id' => $this->source_id, 'amount' => $amount, 'discount' => 0]);
    }
}
