<?php

namespace Tests\Feature\Client\Portal;

use App\Client\Access\CentralGroups;
use App\Client\Portal\PortalActor;
use App\Filament\Resources\Settings\AccessGroups\Pages\EditAccessGroup;
use App\Filament\Resources\Settings\Users\Pages\CreateUser;
use App\Filament\Resources\Settings\Users\Pages\EditUser;
use App\Models\Settings\AccessGroup;
use App\Models\User;
use Filament\Forms\Components\CheckboxList;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * The Portal group is the portal's own staff identity: it reads every customer, so a person put in it (a buyer
 * given a staff login, REV-044) would read them all. Only the Portal user may hold it, whatever the way in.
 */
class PortalGroupGuardTest extends TestCase
{
    private AccessGroup $portal;

    private AccessGroup $sales;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->actingAsAdmin();
        $this->portal = CentralGroups::find(CentralGroups::PORTAL);
        $this->sales = CentralGroups::find(CentralGroups::SALES);
    }

    /** Someone who was put in the group before the rule. */
    private function memberFromBefore(): User
    {
        $person = User::factory()->create(['access_type' => 'operator', 'is_active' => true]);
        DB::table('access_group_users')->insert(['access_group_id' => $this->portal->id, 'user_id' => $person->id]);

        return $person;
    }

    public function test_the_users_screen_does_not_offer_the_portal_group_for_a_person(): void
    {
        $person = User::factory()->create(['access_type' => 'operator']);
        $offers = fn (CheckboxList $field): bool => ! array_key_exists($this->portal->id, $field->getOptions()) && array_key_exists($this->sales->id, $field->getOptions());

        Livewire::test(CreateUser::class)->assertFormFieldExists('accessGroups', $offers);
        Livewire::test(EditUser::class, ['record' => $person->getRouteKey()])->assertFormFieldExists('accessGroups', $offers);
    }

    public function test_the_portal_group_sent_by_the_browser_anyway_is_refused(): void
    {
        $person = User::factory()->create(['access_type' => 'operator']);

        Livewire::test(EditUser::class, ['record' => $person->getRouteKey()])
            ->fillForm(['accessGroups' => [(string) $this->sales->id, (string) $this->portal->id]])
            ->call('save')
            ->assertHasFormErrors(['accessGroups.1']);

        $this->assertSame([], $person->accessGroups()->pluck('name')->all());
    }

    public function test_the_portal_groups_own_page_offers_only_the_portal_user(): void
    {
        $person = User::factory()->create(['access_type' => 'operator', 'is_active' => true]);
        $actor = PortalActor::user();

        Livewire::test(EditAccessGroup::class, ['record' => $this->portal->getRouteKey()])
            ->assertFormFieldExists('users', fn (CheckboxList $field): bool => array_keys($field->getOptions()) === [$actor->id]);
        Livewire::test(EditAccessGroup::class, ['record' => $this->sales->getRouteKey()])
            ->assertFormFieldExists('users', fn (CheckboxList $field): bool => array_key_exists($person->id, $field->getOptions()));
    }

    public function test_no_other_way_in_links_a_person_to_the_portal_group(): void
    {
        $person = User::factory()->create(['access_type' => 'operator']);

        foreach ([fn () => $this->portal->users()->attach($person), fn () => $person->accessGroups()->sync([$this->portal->id])] as $join) {
            $refusal = null;
            try {
                $join();
            } catch (RuntimeException $e) {
                $refusal = $e->getMessage();
            }
            $this->assertStringContainsString('Buyer Accounts', (string) $refusal, 'a person joined the Portal group');
        }
        $this->assertFalse(CentralGroups::isMember($person, CentralGroups::PORTAL));

        $person->accessGroups()->sync([$this->sales->id]);
        $this->assertTrue(CentralGroups::isMember($person, CentralGroups::SALES), 'every other group is given as before');
    }

    public function test_the_portal_user_keeps_its_group(): void
    {
        $actor = PortalActor::user();
        $actor->accessGroups()->detach();
        $actor->accessGroups()->attach($this->portal);

        $this->assertTrue(CentralGroups::isMember($actor, CentralGroups::PORTAL));
        Livewire::test(EditUser::class, ['record' => $actor->getRouteKey()])
            ->assertFormFieldExists('accessGroups', fn (CheckboxList $field): bool => array_key_exists($this->portal->id, $field->getOptions()));
    }

    public function test_someone_put_in_the_group_before_the_rule_is_shown_and_can_be_taken_out(): void
    {
        $person = $this->memberFromBefore();

        Livewire::test(EditAccessGroup::class, ['record' => $this->portal->getRouteKey()])
            ->assertFormFieldExists('users', fn (CheckboxList $field): bool => array_key_exists($person->id, $field->getOptions()));
        Livewire::test(EditUser::class, ['record' => $person->getRouteKey()])
            ->assertFormSet(['accessGroups' => [(string) $this->portal->id]])
            ->fillForm(['accessGroups' => [(string) $this->sales->id]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([$this->sales->id], $person->accessGroups()->pluck('access_groups.id')->all());
    }
}
