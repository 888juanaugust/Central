<?php

declare(strict_types=1);

namespace Tests\Feature\Client;

use App\Filament\Resources\Company\Branches\Pages\ManageBranches;
use Livewire\Livewire;
use Tests\TestCase;

/** A table's filter button shows how many filters are on, and no number when none is; its accessible name holds what the button shows. */
class FilterButtonTest extends TestCase
{
    /** The class that takes the count off the button. */
    private const HIDES_COUNT = '[&_.fi-icon-btn-badge-ctn]:hidden';

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableAllModules();
        $this->seed();
        $this->actingAsAdmin();
    }

    public function test_the_filter_button_names_the_count_it_shows(): void
    {
        // Branches opens with its Active filter on.
        Livewire::test(ManageBranches::class)
            ->assertSeeHtml('aria-label="Filter, 1 active"')
            ->assertDontSeeHtml(self::HIDES_COUNT);
    }

    public function test_with_no_filter_on_the_button_is_bare(): void
    {
        // No "0" stands on the funnel, and the name is the plain one: nothing shown, nothing more said.
        Livewire::test(ManageBranches::class)
            ->removeTableFilters()
            ->assertSeeHtml(self::HIDES_COUNT)
            ->assertSeeHtml('aria-label="Filter"')
            ->assertDontSeeHtml('aria-label="Filter, 0 active"');
    }

    public function test_the_name_is_in_the_viewers_language(): void
    {
        app()->setLocale('id');

        Livewire::test(ManageBranches::class)->assertSeeHtml('aria-label="Filter, 1 aktif"');
    }
}
