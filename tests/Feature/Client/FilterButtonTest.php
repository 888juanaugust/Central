<?php

declare(strict_types=1);

namespace Tests\Feature\Client;

use App\Filament\Resources\Company\Branches\Pages\ManageBranches;
use Livewire\Livewire;
use Tests\TestCase;

/** A table's filter button carries its count only while a filter is on: with none, the funnel stands bare. */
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

    public function test_the_count_shows_while_a_filter_is_on(): void
    {
        // Branches opens with its Active filter on.
        Livewire::test(ManageBranches::class)
            ->assertSeeHtml('aria-label="1 active filter(s)"')
            ->assertDontSeeHtml(self::HIDES_COUNT);
    }

    public function test_no_count_shows_with_no_filter_on(): void
    {
        // No "0" stands on the funnel; the name still tells a screen reader that nothing is filtered.
        Livewire::test(ManageBranches::class)
            ->removeTableFilters()
            ->assertSeeHtml('aria-label="0 active filter(s)"')
            ->assertSeeHtml(self::HIDES_COUNT);
    }
}
