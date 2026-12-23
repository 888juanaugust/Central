<?php

declare(strict_types=1);

namespace Tests\Feature\Client;

use App\Filament\Resources\Company\Branches\Pages\ManageBranches;
use Livewire\Livewire;
use Tests\TestCase;

/** A table's filter button shows how many filters are on; its accessible name carries that number, so the name holds what the button shows. */
class FilterButtonNameTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->enableAllModules();
        $this->seed();
        $this->actingAsAdmin();
    }

    public function test_the_filter_button_names_the_count_it_shows(): void
    {
        // Branches opens with its Active filter on; taking every filter off leaves the count at nought.
        Livewire::test(ManageBranches::class)
            ->assertSeeHtml('aria-label="Filter, 1 active"')
            ->removeTableFilters()
            ->assertSeeHtml('aria-label="Filter, 0 active"')
            ->assertDontSeeHtml('aria-label="Filter"');
    }

    public function test_the_name_is_in_the_viewers_language(): void
    {
        app()->setLocale('id');

        Livewire::test(ManageBranches::class)->assertSeeHtml('aria-label="Filter, 1 aktif"');
    }
}
