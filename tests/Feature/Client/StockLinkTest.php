<?php

namespace Tests\Feature\Client;

use App\Domain\Access\Hak;
use App\Domain\Access\HakAkses;
use App\Domain\Access\MenuKey;
use App\Filament\Pages\Inventory\StockByWarehouse;
use App\Filament\Resources\Inventory\Items\Pages\ListItems;
use App\Models\Settings\UserRightOverride;
use Livewire\Livewire;
use Tests\Feature\Client\Support\OrderFlow;
use Tests\TestCase;

/** REV-038: the items list's stock figure opens Stock by Warehouse only for whoever may open it. */
class StockLinkTest extends TestCase
{
    use OrderFlow;

    public function test_the_stock_figure_links_only_where_the_screen_opens(): void
    {
        $this->prepareOrderFlow();
        $link = StockByWarehouse::getUrl(['item' => $this->item->id]);

        $this->actingAs($this->inventory);
        Livewire::test(ListItems::class)->assertCanSeeTableRecords([$this->item])->assertSeeHtml(e($link));

        UserRightOverride::query()->create(['user_id' => $this->inventory->id, 'menu_key' => MenuKey::StockByWarehouse->value, 'right' => Hak::View->value, 'allowed' => false]);
        app(HakAkses::class)->forget($this->inventory);
        $this->get($link)->assertForbidden();
        Livewire::test(ListItems::class)->assertCanSeeTableRecords([$this->item])->assertDontSeeHtml(e($link));
    }
}
