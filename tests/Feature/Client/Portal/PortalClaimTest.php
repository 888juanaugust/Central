<?php

namespace Tests\Feature\Client\Portal;

use App\Client\Domain\Claims\ClaimStatus;
use App\Client\Domain\Claims\ReturnClaims;
use App\Client\Domain\Stock\DamagedGoods;
use App\Client\Filament\Resources\ReturnClaims\ReturnClaimResource;
use App\Client\Http\ReturnClaimPhotoController;
use App\Client\Models\ReturnClaim;
use App\Client\Models\ReturnClaimPhoto;
use App\Client\Portal\Domain\PortalClaims;
use App\Client\Portal\Filament\Resources\Claims\Pages\ListClaims;
use App\Client\Portal\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Client\Portal\PortalActor;
use App\Client\Screens\CentralScreen;
use App\Domain\Access\Hak;
use App\Domain\Access\HakAkses;
use App\Models\Settings\UserRightOverride;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\Feature\Client\Support\Buyer;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/**
 * A buyer files a return claim from the portal: within the claim days (Monday to
 * Saturday) of receiving the goods, on their own approved invoice, with photos.
 * It is a real return claim in the Portal account's name; the team is told and
 * Purchasing's key decides it; the photos reach only staff with the right.
 */
class PortalClaimTest extends TestCase
{
    use Buyer, OrderFlow;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 20, cost: 60_000);
        Storage::fake(ReturnClaimPhoto::DISK);
    }

    private function claims(): PortalClaims
    {
        return app(PortalClaims::class);
    }

    /** @return list<string> */
    private function photos(int $count = 1): array
    {
        return collect(range(1, $count))->map(fn (int $n) => UploadedFile::fake()->image("barang-{$n}.jpg")->store(ReturnClaimPhoto::DIRECTORY, ReturnClaimPhoto::DISK))->all();
    }

    private function goTo(string $date): void
    {
        Carbon::setTestNow($date.' 09:00:00');
        CarbonImmutable::setTestNow($date.' 09:00:00');
    }

    public function test_the_claim_window_counts_monday_to_saturday_from_the_goods_received(): void
    {
        $invoice = $this->invoice(5, 100_000, date: '2026-10-15'); // a Thursday, no surat jalan: it ages from its own date

        // Friday, Saturday, (Sunday skipped), Monday.
        $this->assertSame('2026-10-19', $this->claims()->deadline($invoice)->toDateString());
    }

    public function test_a_buyer_files_a_claim_with_photos_and_the_team_is_told(): void
    {
        $invoice = $this->invoice(5, 100_000);
        $buyer = $this->buyer();
        $line = $invoice->lines()->first();
        // Marketing reads Return Claims; this one has the screen taken away, so it hears of the claim without the link.
        UserRightOverride::query()->create(['user_id' => $this->marketing->id, 'menu_key' => CentralScreen::ReturnClaims->value, 'right' => Hak::View->value, 'allowed' => false]);
        app(HakAkses::class)->forget($this->marketing);

        $claim = $this->claims()->file($buyer, $invoice, [$line->id => '2'], 'damaged', 'Cracked housing', $this->photos(2));

        $this->assertSame(ClaimStatus::FILED, $claim->status);
        $this->assertSame(PortalActor::user()->id, $claim->filed_by, 'filed in the Portal account\'s name');
        $this->assertSame($buyer->id, $claim->customer_user_id);
        $this->assertSame('Damaged: Cracked housing', $claim->reason);
        $this->assertSame($this->gudangJakarta->id, $claim->warehouse_id);
        $this->assertSame('2.0000', $claim->lines()->first()->base_quantity);
        $this->assertSame(DamagedGoods::DAMAGED, $claim->lines()->first()->condition);
        $this->assertCount(2, $claim->photos);
        foreach ($claim->photos as $photo) {
            Storage::disk(ReturnClaimPhoto::DISK)->assertExists($photo->path);
            $this->assertGreaterThan(0, $photo->size);
        }

        foreach ([$this->sales, $this->marketing] as $seat) {
            $this->assertTrue(DB::table('notifications')->where('notifiable_id', $seat->id)->where('data', 'like', '%'.$invoice->number.'%')->exists(), 'the team hears of it');
        }
        $this->assertStringContainsString('return-claims', (string) DB::table('notifications')->where('notifiable_id', $this->sales->id)->value('data'), 'the sales seat gets the link');
        $this->assertStringNotContainsString('return-claims', (string) DB::table('notifications')->where('notifiable_id', $this->marketing->id)->value('data'), 'a seat without the screen gets no link');

        // Purchasing's key decides it like any other claim; the Portal account never could.
        $this->actingAs($this->inventory);
        $return = app(ReturnClaims::class)->verify($claim, $this->inventory, today()->toDateString());
        $this->assertSame(ClaimStatus::VERIFIED, $claim->fresh()->status);
        $this->assertSame($this->inventory->id, $return->created_by);
    }

    public function test_a_claim_after_the_window_is_refused(): void
    {
        $invoice = $this->invoice(5, 100_000, date: '2026-10-15');
        $buyer = $this->buyer();
        $this->goTo('2026-10-20');

        $this->assertFalse($this->claims()->canClaim($buyer, $invoice));
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('closed on');
        $this->claims()->file($buyer, $invoice, [$invoice->lines()->first()->id => '1'], 'short', null, $this->photos());
    }

    public function test_more_than_was_invoiced_is_refused(): void
    {
        $invoice = $this->invoice(5, 100_000);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('only 5.0000 more');
        $this->claims()->file($this->buyer(), $invoice, [$invoice->lines()->first()->id => '6'], 'wrong', null, $this->photos());
    }

    public function test_photos_a_problem_and_a_quantity_are_required(): void
    {
        $invoice = $this->invoice(5, 100_000);
        $buyer = $this->buyer();
        $lineId = $invoice->lines()->first()->id;

        foreach ([
            fn () => $this->claims()->file($buyer, $invoice, [$lineId => '1'], 'damaged', null, []),
            fn () => $this->claims()->file($buyer, $invoice, [$lineId => '1'], 'damaged', null, $this->photos(6)),
            fn () => $this->claims()->file($buyer, $invoice, [$lineId => '1'], 'late', null, $this->photos()),
            fn () => $this->claims()->file($buyer, $invoice, [$lineId => '0'], 'damaged', null, $this->photos()),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('refused');
            } catch (RuntimeException) {
            }
        }
        $this->assertSame(0, ReturnClaim::query()->count());
    }

    public function test_only_a_fresh_jpeg_png_or_webp_upload_counts_as_a_photo(): void
    {
        $invoice = $this->invoice(5, 100_000);
        $buyer = $this->buyer();
        $lineId = $invoice->lines()->first()->id;
        $disk = Storage::disk(ReturnClaimPhoto::DISK);
        $disk->put('price-lists/supplier.xlsx', 'not a photo');
        $disk->put(ReturnClaimPhoto::DIRECTORY.'/drawing.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $taken = $this->claims()->file($buyer, $invoice, [$lineId => '1'], 'damaged', null, $this->photos())->photos()->sole()->path;

        foreach ([['price-lists/supplier.xlsx'], [ReturnClaimPhoto::DIRECTORY.'/../price-lists/supplier.xlsx'], [ReturnClaimPhoto::DIRECTORY.'/drawing.svg'], [$taken], [ReturnClaimPhoto::DIRECTORY.'/missing.jpg']] as $photos) {
            try {
                $this->claims()->file($buyer, $invoice, [$lineId => '1'], 'damaged', null, $photos);
                $this->fail('refused: '.$photos[0]);
            } catch (RuntimeException) {
            }
        }
        $this->assertSame(1, ReturnClaim::query()->count());
    }

    public function test_another_customers_invoice_is_refused(): void
    {
        $other = $this->sampleCustomer(['name' => 'Other', 'number' => 'C-O', 'branch_id' => $this->jakarta->id]);
        $invoice = $this->invoice(5, 100_000);

        $stranger = $this->buyer($other);
        $this->assertFalse($this->claims()->canClaim($stranger, $invoice));
        $this->expectException(RuntimeException::class);
        $this->claims()->file($stranger, $invoice, [$invoice->lines()->first()->id => '1'], 'damaged', null, $this->photos());
    }

    public function test_the_buyer_files_from_the_invoice_page_and_sees_it_under_claims(): void
    {
        $invoice = $this->invoice(5, 100_000);
        $line = $invoice->lines()->first();
        $this->actingAsBuyer($this->buyer());

        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])
            ->assertActionVisible('claim')
            ->callAction('claim', [
                'problem' => 'short',
                'lines' => [['line_id' => $line->id, 'quantity' => '1']],
                'note' => 'One box missing',
                'photos' => [UploadedFile::fake()->image('dus.jpg')],
            ])
            ->assertHasNoActionErrors();

        $claim = ReturnClaim::query()->sole();
        $this->assertSame('Short delivered: One box missing', $claim->reason);
        $this->assertCount(1, $claim->photos);
        Livewire::test(ListClaims::class)->assertCanSeeTableRecords([$claim]);
    }

    public function test_the_claim_button_is_gone_once_the_window_closes(): void
    {
        $invoice = $this->invoice(5, 100_000, date: '2026-10-15');
        $this->goTo('2026-10-20');
        $this->actingAsBuyer($this->buyer());

        Livewire::test(ViewInvoice::class, ['record' => $invoice->getRouteKey()])->assertActionHidden('claim');
    }

    public function test_the_claims_list_shows_only_the_buyers_own_customer(): void
    {
        $other = $this->sampleCustomer(['name' => 'Other', 'number' => 'C-O', 'branch_id' => $this->jakarta->id]);
        $ours = $this->invoice(5, 100_000);
        $mine = $this->claims()->file($this->buyer(), $ours, [$ours->lines()->first()->id => '1'], 'damaged', null, $this->photos());
        $this->customer = $other;
        $foreign = $this->invoice(5, 100_000);
        $theirs = $this->claims()->file($this->buyer($other), $foreign, [$foreign->lines()->first()->id => '1'], 'damaged', null, $this->photos());
        $this->actingAsBuyer($this->buyer($mine->customer));

        Livewire::test(ListClaims::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs]);
    }

    public function test_the_photos_reach_only_staff_with_the_right_through_a_signed_link(): void
    {
        $invoice = $this->invoice(5, 100_000);
        $claim = $this->claims()->file($this->buyer(), $invoice, [$invoice->lines()->first()->id => '1'], 'damaged', null, $this->photos());
        $photo = $claim->photos()->sole();
        $url = ReturnClaimPhotoController::url($photo);

        auth()->guard('web')->forgetUser();
        $this->get($url)->assertForbidden(); // nobody signed in on the staff side
        $this->actingAs($this->finance);
        $this->get($url)->assertForbidden(); // no right on Return Claims
        $this->actingAs($this->sales);
        $this->get('/admin/return-claim-photos/'.$photo->id)->assertForbidden(); // unsigned
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    }

    public function test_the_staff_claim_page_names_the_buyer_and_shows_the_photos(): void
    {
        $invoice = $this->invoice(5, 100_000);
        $buyer = $this->buyer();
        $claim = $this->claims()->file($buyer, $invoice, [$invoice->lines()->first()->id => '1'], 'wrong', null, $this->photos(2));

        $this->actingAs($this->sales);
        $this->get(ReturnClaimResource::getUrl('view', ['record' => $claim]))
            ->assertOk()
            ->assertSee($buyer->name)
            ->assertSee('/admin/return-claim-photos/'.$claim->photos()->first()->id, false);
    }
}
