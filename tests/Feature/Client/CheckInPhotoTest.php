<?php

namespace Tests\Feature\Client;

use App\Client\Access\CentralGroups;
use App\Client\Http\CheckInPhotoController;
use App\Client\Models\CheckInPhoto;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Domain\Posting\DocumentRepository;
use App\Filament\Resources\Sales\CheckIns\Pages\CreateCheckIn;
use App\Filament\Resources\Sales\CheckIns\Pages\EditCheckIn;
use App\Filament\Resources\Sales\CheckIns\Pages\ListCheckIns;
use App\Models\Company\AuditLog;
use App\Models\Company\Employee;
use App\Models\Sales\CheckIn;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** A check-in carries photos of the visit, as evidence: added, never taken away, and seen only by those who may see check-ins (REV-049). */
class CheckInPhotoTest extends TestCase
{
    use OrderFlow;

    private Employee $salesman;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        app(Preferensi::class)->set(PreferensiKey::SalesExtras, true);
        $this->salesman = $this->sampleEmployee(['is_salesman' => true]);
        Storage::fake(CheckInPhoto::DISK);
        $this->actingAs($this->sales);
    }

    /** @param  list<UploadedFile>  $photos */
    private function checkIn(array $photos): Testable
    {
        return Livewire::test(CreateCheckIn::class)->fillForm([
            'customer_id' => $this->customer->id,
            'customer_name' => $this->customer->name,
            'salesman_id' => $this->salesman->id,
            'photos' => $photos,
        ])->call('create');
    }

    /** @return list<UploadedFile> */
    private function photos(int $count = 1): array
    {
        return array_map(fn (int $n) => UploadedFile::fake()->image("kunjungan-{$n}.jpg"), range(1, $count));
    }

    public function test_a_visit_keeps_its_photos_on_the_private_disk(): void
    {
        $this->checkIn($this->photos(2))->assertHasNoFormErrors();

        $photos = CheckIn::query()->sole()->photos;
        $this->assertCount(2, $photos);
        foreach ($photos as $photo) {
            $this->assertStringStartsWith(CheckInPhoto::DIRECTORY.'/', $photo->path);
            Storage::disk(CheckInPhoto::DISK)->assertExists($photo->path);
            $this->assertGreaterThan(0, $photo->size);
        }
    }

    public function test_a_photo_is_optional_until_the_rule_asks_for_one(): void
    {
        $this->checkIn([])->assertHasNoFormErrors();
        $this->assertCount(0, CheckIn::query()->sole()->photos);

        app(Preferensi::class)->set(PreferensiKey::CheckInPhotoRequired, true);
        $this->checkIn([])->assertHasFormErrors(['photos' => 'required']);
        $this->assertSame(1, CheckIn::query()->count());
        $this->checkIn($this->photos())->assertHasNoFormErrors();
    }

    public function test_only_photos_and_at_most_three(): void
    {
        $this->checkIn($this->photos(4))->assertHasFormErrors(['photos']);
        $this->checkIn([UploadedFile::fake()->create('laporan.pdf', 20, 'application/pdf')])->assertHasFormErrors(['photos']);

        $this->assertSame(0, CheckIn::query()->count());
        $this->assertSame([], Storage::disk(CheckInPhoto::DISK)->allFiles(CheckInPhoto::DIRECTORY), 'a refused check-in leaves no file behind');
    }

    public function test_a_later_photo_is_added_and_the_saved_ones_stay(): void
    {
        $this->checkIn($this->photos())->assertHasNoFormErrors();
        $visit = CheckIn::query()->sole();
        $first = $visit->photos()->sole();

        $page = Livewire::test(EditCheckIn::class, ['record' => $visit->getRouteKey()])
            ->assertSee('/admin/check-in-photos/'.$first->id, false)
            ->fillForm(['notes' => 'Stok menipis', 'photos' => $this->photos(2)])
            ->call('save')->assertHasNoFormErrors();
        $this->assertCount(3, $visit->photos()->get());

        // A second save on the same page adds nothing again, and a full visit takes no more.
        $page->call('save')->assertHasNoFormErrors();
        $this->assertCount(3, $visit->photos()->get());
        $page->assertFormFieldHidden('photos');
        $this->assertTrue($visit->photos()->whereKey($first->id)->exists());
        $this->assertSame(2, AuditLog::query()->where('action', 'photos_added')->count(), 'each time photos came in is on the record');
    }

    public function test_the_list_counts_the_photos_and_shows_them(): void
    {
        $this->checkIn($this->photos(2));
        $visit = CheckIn::query()->sole();

        Livewire::test(ListCheckIns::class)
            ->assertTableColumnStateSet('photos_count', 2, $visit)
            ->callTableColumnAction('photos_count', $visit)
            ->assertHasNoErrors();
        $this->view('client.check-ins.photos', ['checkIn' => $visit])
            ->assertSee('/admin/check-in-photos/'.$visit->photos()->first()->id, false);
    }

    public function test_a_photo_opens_only_through_a_signed_link_to_those_who_may_see_check_ins(): void
    {
        $this->checkIn($this->photos());
        $photo = CheckIn::query()->sole()->photos()->sole();
        $url = CheckInPhotoController::url($photo);

        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get('/admin/check-in-photos/'.$photo->id)->assertForbidden(); // unsigned
        $this->actingAs($this->member(CentralGroups::MANAGER, [$this->jakarta]));
        $this->get($url)->assertOk(); // reads check-ins, changes none
        $this->actingAs($this->inventory);
        $this->get($url)->assertForbidden(); // no right on Check-ins
        auth()->guard('web')->forgetUser();
        $this->get($url)->assertForbidden();
    }

    public function test_deleting_the_check_in_deletes_its_photos(): void
    {
        $this->checkIn($this->photos(2));
        $visit = CheckIn::query()->sole();
        $this->actingAsAdmin();

        app(DocumentRepository::class)->delete($visit);

        $this->assertSame(0, CheckInPhoto::query()->count());
        $this->assertSame([], Storage::disk(CheckInPhoto::DISK)->allFiles(CheckInPhoto::DIRECTORY));
    }
}
