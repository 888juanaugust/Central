<?php

namespace Tests\Feature\Client;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Claims\ExpenseClaims;
use App\Client\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Client\Filament\Resources\ExpenseClaims\Pages\CreateExpenseClaim;
use App\Client\Http\ExpenseClaimPhotoController;
use App\Client\Models\ExpenseClaim;
use App\Client\Models\ExpenseClaimPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** A sales user's expense claim carries photos of the receipt; they reach only those who may see the claim. */
class ExpenseClaimPhotoTest extends TestCase
{
    use OrderFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        Storage::fake(ExpenseClaimPhoto::DISK);
    }

    /** @return list<string> */
    private function photos(int $count = 1): array
    {
        return collect(range(1, $count))->map(fn (int $n) => UploadedFile::fake()->image("struk-{$n}.jpg")->store(ExpenseClaimPhoto::DIRECTORY, ExpenseClaimPhoto::DISK))->all();
    }

    private function file(array $photos): ExpenseClaim
    {
        return app(ExpenseClaims::class)->file($this->sales, $this->customer, today()->toDateString(), 45_000, 'Parkir dan bensin', $photos);
    }

    public function test_a_claim_keeps_its_receipt_photos_and_photos_stay_optional(): void
    {
        $this->actingAs($this->sales);
        $claim = $this->file($this->photos(2));

        $this->assertCount(2, $claim->photos);
        foreach ($claim->photos as $photo) {
            Storage::disk(ExpenseClaimPhoto::DISK)->assertExists($photo->path);
            $this->assertGreaterThan(0, $photo->size);
        }
        $this->assertCount(0, $this->file([])->photos, 'a claim without a photo is still filed');
    }

    public function test_only_a_fresh_photo_in_the_claims_folder_counts_and_at_most_five(): void
    {
        $this->actingAs($this->sales);
        $disk = Storage::disk(ExpenseClaimPhoto::DISK);
        $disk->put('price-lists/supplier.xlsx', 'not a photo');
        $disk->put(ExpenseClaimPhoto::DIRECTORY.'/drawing.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $taken = $this->file($this->photos())->photos()->sole()->path;

        foreach ([['price-lists/supplier.xlsx'], [ExpenseClaimPhoto::DIRECTORY.'/../price-lists/supplier.xlsx'], [ExpenseClaimPhoto::DIRECTORY.'/drawing.svg'], [$taken], [ExpenseClaimPhoto::DIRECTORY.'/missing.jpg'], $this->photos(6)] as $photos) {
            try {
                $this->file($photos);
                $this->fail('refused: '.$photos[0]);
            } catch (RuntimeException) {
            }
        }
        $this->assertSame(1, ExpenseClaim::query()->count(), 'no refused claim was kept');
    }

    public function test_the_form_files_the_claim_with_its_photos(): void
    {
        $this->actingAs($this->sales);
        Livewire::test(CreateExpenseClaim::class)
            ->fillForm([
                'trans_date' => today()->toDateString(),
                'amount' => 30_000,
                'description' => 'Ojek ke toko',
                'photos' => [UploadedFile::fake()->image('struk.jpg')],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertCount(1, ExpenseClaim::query()->sole()->photos);
    }

    public function test_the_photos_reach_only_those_who_may_see_the_claim_through_a_signed_link(): void
    {
        $this->actingAs($this->sales);
        $photo = $this->file($this->photos())->photos()->sole();
        $url = ExpenseClaimPhotoController::url($photo);

        auth()->guard('web')->forgetUser();
        $this->get($url)->assertForbidden(); // nobody signed in on the staff side
        $this->actingAs($this->member(CentralGroups::SALES, [$this->jakarta]));
        $this->get($url)->assertNotFound(); // another salesperson's claim
        $this->actingAs($this->inventory);
        $this->get($url)->assertForbidden(); // no right on Expense Claims
        $this->actingAs($this->finance);
        $this->get('/admin/expense-claim-photos/'.$photo->id)->assertForbidden(); // unsigned
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->actingAs($this->sales);
        $this->get($url)->assertOk();
    }

    public function test_the_claim_page_shows_the_photos(): void
    {
        $this->actingAs($this->sales);
        $claim = $this->file($this->photos(2));

        $this->actingAs($this->finance);
        $this->get(ExpenseClaimResource::getUrl('view', ['record' => $claim]))
            ->assertOk()
            ->assertSee('/admin/expense-claim-photos/'.$claim->photos()->first()->id, false);
    }
}
