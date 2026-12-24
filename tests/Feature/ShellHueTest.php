<?php

namespace Tests\Feature;

use App\Domain\Access\MenuKey;
use App\Domain\Access\Screens;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Filament\Modul;
use App\Filament\Shell\Hue;
use App\Filament\Shell\Menu;
use App\Models\Settings\AccessGroup;
use App\Models\User;
use Tests\TestCase;

/** A screen's icon colour: its place in its module group, never what a user may see or what is switched on. */
class ShellHueTest extends TestCase
{
    public function test_a_groups_screens_walk_the_ten_hues_in_order(): void
    {
        foreach (Modul::cases() as $modul) {
            foreach (Screens::of($modul) as $position => $key) {
                $this->assertSame(Hue::NAMES[$position % 10], Hue::of($key), $key->value);
            }
        }
    }

    public function test_a_screens_hue_does_not_depend_on_who_looks_or_on_a_module_switch(): void
    {
        $this->seed();
        $this->enableAllModules();
        $this->actingAsAdmin();
        // Sales does not see every screen listed before this one, and two of them (commissions, targets) are Sales extras.
        $screen = MenuKey::ECommerceLinks;
        $before = Hue::of($screen);
        $everything = $this->tilesBefore($screen);

        $sales = User::factory()->create(['is_active' => true]);
        AccessGroup::query()->where('name', 'Sales')->firstOrFail()->users()->attach($sales);
        $this->actingAs($sales);
        $this->freshRequest();
        $seen = $this->tilesBefore($screen);
        $this->assertLessThan(count($everything), count($seen), 'the user misses a screen listed before this one');

        app(Preferensi::class)->set(PreferensiKey::SalesExtras, false);
        $this->freshRequest();
        $this->assertLessThan(count($seen), count($this->tilesBefore($screen)), 'the switch takes away a screen listed before this one');

        $this->assertSame($before, Hue::of($screen));
    }

    /** @return list<string> the screens ahead of this one in its group that the signed-in user has a tile for */
    private function tilesBefore(MenuKey $screen): array
    {
        $ahead = [];
        foreach (Screens::of($screen->modul()) as $key) {
            if ($key === $screen) {
                break;
            }
            $ahead[] = $key->value;
        }
        $tiles = collect(Menu::forUser())->flatMap(fn (array $group) => array_column($group['tiles'], 'key'))->all();

        return array_values(array_intersect($ahead, $tiles));
    }
}
