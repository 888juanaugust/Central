<?php

namespace Tests\Feature\Client;

use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Filament\Resources\Sales\CheckIns\Pages\CreateCheckIn;
use App\Filament\Resources\Sales\CheckIns\Pages\EditCheckIn;
use App\Models\Company\Employee;
use App\Models\Sales\CheckIn;
use App\Models\Sales\Customer;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** Where a visit was: a number that is no place on earth is refused on the form, not by the database. */
class CheckInLocationTest extends TestCase
{
    private Customer $customer;

    private Employee $salesman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        app(Preferensi::class)->set(PreferensiKey::SalesExtras, true);
        $this->actingAsAdmin();
        $this->customer = $this->sampleCustomer();
        $this->salesman = $this->sampleEmployee(['is_salesman' => true]);
    }

    public function test_a_number_that_is_no_coordinate_is_refused_on_its_field(): void
    {
        $this->checkIn('62087634000000', '106845599000000')
            ->assertHasFormErrors(['latitude' => 'max', 'longitude' => 'max']);
        $this->checkIn('-90.1', '-180.1')
            ->assertHasFormErrors(['latitude' => 'min', 'longitude' => 'min']);

        $this->assertSame(0, CheckIn::query()->count());
    }

    public function test_a_visit_keeps_its_place_and_needs_none(): void
    {
        $this->checkIn('-6.2087634', '106.8455990')->assertHasNoFormErrors();
        $this->checkIn('', '')->assertHasNoFormErrors();

        [$placed, $unplaced] = CheckIn::query()->orderBy('id')->get()->all();
        $this->assertSame(['-6.2087634', '106.8455990'], [$placed->latitude, $placed->longitude]);
        $this->assertSame([null, null], [$unplaced->latitude, $unplaced->longitude]);
    }

    public function test_a_saved_visit_can_be_changed(): void
    {
        $this->checkIn('', '');
        $visit = CheckIn::query()->sole();

        Livewire::test(EditCheckIn::class, ['record' => $visit->getRouteKey()])
            ->fillForm(['latitude' => '-6.2087634', 'longitude' => '106.8455990'])
            ->call('save')->assertHasNoFormErrors();

        $this->assertSame('-6.2087634', $visit->fresh()->latitude);
        $this->assertSame(auth()->id(), $visit->fresh()->updated_by);
    }

    private function checkIn(string $latitude, string $longitude): Testable
    {
        return Livewire::test(CreateCheckIn::class)->fillForm([
            'customer_id' => $this->customer->id,
            'customer_name' => 'Toko Maju',
            'salesman_id' => $this->salesman->id,
            'latitude' => $latitude,
            'longitude' => $longitude,
        ])->call('create');
    }
}
