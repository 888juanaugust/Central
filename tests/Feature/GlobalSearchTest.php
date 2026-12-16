<?php

namespace Tests\Feature;

use App\Client\Access\CentralGroups;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Livewire\GlobalSearch;
use Livewire\Livewire;
use Tests\TestCase;

/** The search box in the panel's top bar: any keyword, as any role, answers without an error. */
class GlobalSearchTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->seedDemo();
        $this->enableAllModules();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_every_searchable_screen_answers_a_keyword_for_the_administrator(): void
    {
        $this->actingAsAdmin();

        foreach (['a', 'Acme', '2026', 'INV-'] as $keyword) {
            $results = Filament::getGlobalSearchProvider()->getResults($keyword);
            $this->assertNotNull($results, $keyword);
        }
        $this->assertNotEmpty(Filament::getGlobalSearchProvider()->getResults('Acme')->getCategories(), 'the demo customer is found');
    }

    public function test_every_central_role_can_search(): void
    {
        foreach ([CentralGroups::FINANCE, CentralGroups::MARKETING, CentralGroups::SALES, CentralGroups::PURCHASING, CentralGroups::WAREHOUSE] as $role) {
            $user = User::factory()->create(['is_active' => true]);
            CentralGroups::claim($role)->users()->attach($user);
            $this->actingAs($user);
            $this->freshRequest();

            $this->assertNotNull(Filament::getGlobalSearchProvider()->getResults('a'), $role);
        }
    }

    public function test_the_search_box_renders_its_results(): void
    {
        $this->actingAsAdmin();

        Livewire::test(GlobalSearch::class)
            ->set('search', 'a')
            ->assertOk()
            ->assertSee('Acme Trading');
    }
}
