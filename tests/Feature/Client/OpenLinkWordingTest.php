<?php

namespace Tests\Feature\Client;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Notify\Notify;
use App\Client\Domain\Warehouse\WarehouseBinder;
use App\Client\Filament\Pages\CountSheets;
use App\Client\Filament\Pages\OrderApprovals;
use App\Client\Filament\Resources\ExpenseClaims\Pages\ListExpenseClaims;
use App\Client\Filament\Resources\ReturnClaims\Pages\ListReturnClaims;
use App\Client\Filament\Resources\SettlementClaims\Pages\ListSettlementClaims;
use App\Domain\Approval\ApprovalEngine;
use App\Models\Inventory\StockOpnameResult;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\Feature\Client\Support\HomeFixtures;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** A link or a button says what it opens: the adjective "Open" is for a status, a filter or a column. */
class OpenLinkWordingTest extends TestCase
{
    use HomeFixtures, OrderFlow;

    public function test_no_link_or_button_of_the_layer_is_labelled_with_the_adjective(): void
    {
        $offenders = [];
        foreach ([app_path('Client'), resource_path('views/client')] as $root) {
            foreach (File::allFiles($root) as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $source = $file->getContents();
                preg_match_all('/__\(\s*([\'"])Open\1\s*\)/', $source, $matches, PREG_OFFSET_CAPTURE);
                foreach ($matches[0] as [, $at]) {
                    $before = substr($source, 0, $at);
                    if ($this->labelsALink($before, str_ends_with($file->getFilename(), '.blade.php'))) {
                        $offenders[] = $file->getPathname().':'.(substr_count($before, "\n") + 1);
                    }
                }
            }
        }

        $this->assertSame([], $offenders, 'Name what the link opens, such as __(\'Open order\').');
    }

    /** In Blade, the nearest tag is a link or a button; in PHP, it is the label of an action. */
    private function labelsALink(string $before, bool $blade): bool
    {
        if ($blade) {
            preg_match_all('/<([a-z][\w:.-]*)/i', $before, $tags);

            return in_array(end($tags[1]), ['a', 'button', 'x-filament::button', 'x-filament::link'], true);
        }
        preg_match_all('/(\w+)::make\(/', $before, $made);

        return preg_match('/->label\(\s*$/', $before) === 1 && str_ends_with((string) end($made[1]), 'Action');
    }

    public function test_the_staff_links_say_what_they_open_in_indonesian(): void
    {
        $this->prepareOrderFlow();
        $this->stock($this->gudangJakarta, 50, date: '2026-05-01');
        $settlement = $this->settlementClaimFiledBy($this->sales);
        $expense = $this->expenseClaimFiledBy($this->sales);
        $return = $this->returnClaimFiledBy($this->sales);

        $gudang = $this->member(CentralGroups::WAREHOUSE, [$this->jakarta]);
        app(WarehouseBinder::class)->bind($this->gudangJakarta, $gudang, $this->owner);
        $this->actingAs($this->owner);
        $delivered = $this->order(4);
        app(ApprovalEngine::class)->approve($delivered, $this->marketing);
        $this->deliver($delivered, 4, $this->gudangJakarta, today()->toDateString());
        $this->artisan('central:opname-sheets')->assertSuccessful();
        $sheet = StockOpnameResult::query()->sole();
        $waiting = $this->order(1);

        app()->setLocale('id');
        $this->actingAs($this->owner);

        Livewire::test(OrderApprovals::class)
            ->assertActionHasLabel(TestAction::make('open')->table($waiting), 'Buka pesanan');
        // The sheet's status badge reads "Terbuka", so only the row's link is looked at.
        Livewire::test(CountSheets::class)
            ->assertActionHasLabel(TestAction::make('open')->table($sheet), 'Buka lembar hitung');
        foreach ([ListSettlementClaims::class => $settlement, ListExpenseClaims::class => $expense, ListReturnClaims::class => $return] as $list => $claim) {
            Livewire::test($list)->assertActionHasLabel(TestAction::make('view')->table($claim), 'Buka klaim');
        }

        app(Notify::class)->send([$this->finance], 'Judul', 'Isi', CountSheets::getUrl());
        $this->assertSame('Lihat', $this->finance->notifications()->latest()->get()->firstWhere('data.title', 'Judul')->data['actions'][0]['label']);
    }
}
