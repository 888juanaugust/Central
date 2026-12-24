<?php

declare(strict_types=1);

namespace App\Client\Filament\Livewire;

use App\Filament\Resources\Sales\Customers\CustomerResource;
use App\Models\Sales\Customer;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A tab of the customer's page that lists the customer's documents. It opens
 * only for a customer the user may read (the customer screen's own query,
 * branches and seat) and only with the right on the documents' screen.
 */
abstract class CustomerTab extends Component implements HasActions, HasSchemas, HasTable
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    #[Locked]
    public int $customerId;

    /** Whether the signed-in user may read this tab at all. */
    abstract public static function allowed(): bool;

    public function mount(int $customerId): void
    {
        abort_unless(static::allowed() && CustomerResource::getEloquentQuery()->whereKey($customerId)->exists(), 403);
        $this->customerId = $customerId;
    }

    protected function customer(): Customer
    {
        return Customer::query()->findOrFail($this->customerId);
    }

    public function render(): View
    {
        return view('client.livewire.customer-tab');
    }
}
