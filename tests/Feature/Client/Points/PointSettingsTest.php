<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Points;

use App\Client\Access\CentralGroups;
use App\Client\Domain\Points\PointSettings;
use App\Client\Domain\Points\PointTerms;
use App\Client\Models\CustomerPointSetting;
use App\Models\Company\AuditLog;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** The Owner's settings for customer points: one set for every company, each change from its date, none ever edited. */
final class PointSettingsTest extends TestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-01 09:00:00');
        $this->owner = $this->actingAsAdmin();
    }

    private function settings(): PointSettings
    {
        return app(PointSettings::class);
    }

    /** @param  array<string, mixed>  $terms */
    private function save(array $terms = [], ?User $by = null): CustomerPointSetting
    {
        return $this->settings()->save($terms + [
            'starts_on' => today()->toDateString(), 'enabled' => true, 'purchase_per_point' => 100_000, 'value_per_point' => 1_000, 'return_percent' => 100, 'months' => 12,
        ], $by ?? $this->owner);
    }

    /** @return list<string> the start dates of the planned changes */
    private function planned(): array
    {
        return array_map(fn (PointTerms $terms): string => $terms->startsOn->toDateString(), $this->settings()->planned());
    }

    public function test_points_are_off_until_the_owner_fills_in_both_amounts(): void
    {
        $this->assertFalse($this->settings()->isOn());
        $this->assertNull($this->settings()->startedOn());

        $this->assertThrows(fn () => $this->save(['purchase_per_point' => null]), RuntimeException::class, 'before points are switched on');
        $this->assertThrows(fn () => $this->save(['value_per_point' => '']), RuntimeException::class, 'before points are switched on');
        $this->assertSame(0, CustomerPointSetting::query()->count());

        $this->save();
        $this->assertTrue($this->settings()->isOn());
        $this->assertSame('2026-10-01', $this->settings()->startedOn()?->toDateString());
    }

    public function test_the_database_refuses_points_switched_on_without_both_amounts(): void
    {
        foreach ([['purchase_per_point' => null], ['value_per_point' => null], ['value_per_point' => 0]] as $missing) {
            $row = $missing + ['starts_on' => '2026-10-01', 'enabled' => true, 'purchase_per_point' => 100_000, 'value_per_point' => 1_000, 'created_at' => now()];
            $this->assertThrows(fn () => DB::transaction(fn () => DB::table('customer_point_settings')->insert($row)), QueryException::class, 'customer_point_settings_amounts');
        }
    }

    public function test_the_amounts_may_stay_empty_while_points_are_off(): void
    {
        $this->save(['enabled' => false, 'purchase_per_point' => null, 'value_per_point' => null]);

        $this->assertFalse($this->settings()->isOn());
        $this->assertNull($this->settings()->on('2026-10-01')?->purchasePerPoint);
        $this->assertNull($this->settings()->startedOn());
    }

    public function test_each_date_reads_the_terms_in_force_on_it(): void
    {
        $this->save(['purchase_per_point' => 100_000]);
        $this->save(['starts_on' => '2026-11-01', 'purchase_per_point' => 200_000]);

        $this->assertNull($this->settings()->on('2026-09-30'));
        $this->assertSame(100_000, $this->settings()->on('2026-10-31')?->purchasePerPoint);
        $this->assertSame(100_000, $this->settings()->on(today()->setDate(2026, 10, 31)->endOfDay())?->purchasePerPoint);
        $this->assertSame(200_000, $this->settings()->on('2026-11-01')?->purchasePerPoint);
    }

    public function test_a_change_never_starts_in_the_past(): void
    {
        $this->assertThrows(fn () => $this->save(['starts_on' => '2026-09-30']), RuntimeException::class, 'starts today or later');
        $this->assertSame(0, CustomerPointSetting::query()->count());
    }

    public function test_a_later_change_replaces_the_planned_ones_from_its_date(): void
    {
        $this->save();
        $this->save(['starts_on' => '2027-02-01', 'value_per_point' => 2_000]);
        $this->assertSame(['2027-02-01'], $this->planned());

        $this->save(['starts_on' => '2027-01-10', 'value_per_point' => 1_500]);

        $this->assertSame(1_000, $this->settings()->on('2027-01-09')?->valuePerPoint);
        $this->assertSame(1_500, $this->settings()->on('2027-02-01')?->valuePerPoint);
        $this->assertSame(['2027-01-10'], $this->planned());
    }

    public function test_a_change_planned_before_another_leaves_that_one_standing(): void
    {
        $this->save(['starts_on' => '2027-01-10', 'value_per_point' => 1_500]);
        $this->save(['starts_on' => '2027-02-01', 'value_per_point' => 2_000]);

        $this->assertSame(['2027-01-10', '2027-02-01'], $this->planned());
        $this->travelTo('2027-01-10 08:00:00');
        $this->assertSame(['2027-02-01'], $this->planned(), 'a change that has started is no longer planned');
    }

    public function test_the_history_says_what_became_of_each_change(): void
    {
        $this->save(['starts_on' => '2026-10-01']); // changed again the same day
        $this->save(['starts_on' => '2026-10-01', 'value_per_point' => 900]);
        $this->travelTo('2026-10-05 09:00:00');
        $this->save(['starts_on' => '2026-10-05']);
        $this->save(['starts_on' => '2026-12-01']);
        $this->save(['starts_on' => '2026-11-01']); // replaces December
        $this->save(['starts_on' => '2027-01-01']);

        $history = $this->settings()->history()->map(fn (array $row): array => [$row['setting']->starts_on->toDateString(), $row['state']])->all();
        $this->assertSame([
            ['2027-01-01', PointSettings::PLANNED],
            ['2026-11-01', PointSettings::PLANNED],
            ['2026-12-01', PointSettings::REPLACED],
            ['2026-10-05', PointSettings::IN_FORCE],
            ['2026-10-01', PointSettings::ENDED],
            ['2026-10-01', PointSettings::REPLACED],
        ], $history, 'the latest change first');
    }

    public function test_the_start_date_stays_when_points_are_switched_off_and_on_again(): void
    {
        $this->save();
        $this->travelTo('2026-11-01 09:00:00');
        $this->save(['enabled' => false]);
        $this->assertFalse($this->settings()->isOn());
        $this->travelTo('2026-12-01 09:00:00');
        $this->save();

        $this->assertTrue($this->settings()->isOn());
        $this->assertFalse($this->settings()->isOn('2026-11-30'));
        $this->assertSame('2026-10-01', $this->settings()->startedOn()?->toDateString());
    }

    public function test_a_planned_start_that_was_replaced_never_counts_as_the_start(): void
    {
        $this->save(['starts_on' => '2026-11-01']);
        $this->save(['starts_on' => '2026-10-20', 'enabled' => false]);

        $this->assertNull($this->settings()->startedOn());
    }

    public function test_only_the_owner_changes_them_and_the_log_holds_old_and_new(): void
    {
        $this->seed();
        $finance = User::factory()->create(['is_active' => true]);
        CentralGroups::claim(CentralGroups::FINANCE)->users()->attach($finance);
        $this->assertThrows(fn () => $this->save(by: $finance), RuntimeException::class, 'Only an administrator');
        $this->assertSame(0, CustomerPointSetting::query()->count());

        $first = $this->save(['value_per_point' => 1_000]);
        $this->assertSame($this->owner->id, (int) $first->created_by);
        $this->save(['value_per_point' => 1_250]);

        [$made, $changed] = AuditLog::query()->where('action', 'point_settings_changed')->orderBy('id')->get()->all();
        $this->assertSame([], $made->meta['before']);
        $this->assertSame(1_000, $made->meta['after']['value_per_point']);
        $this->assertSame(1_000, $changed->meta['before']['value_per_point']);
        $this->assertSame(1_250, $changed->meta['after']['value_per_point']);
        $this->assertSame('2026-10-01', $changed->meta['after']['starts_on']);
        $this->assertSame($this->owner->id, (int) $changed->user_id);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: string}> */
    public static function outOfRange(): array
    {
        return [
            'a rate of nothing' => [['purchase_per_point' => 0], 'above zero'],
            'a value below nothing' => [['value_per_point' => -1_000], 'above zero'],
            'an amount with its separators' => [['purchase_per_point' => '100.000'], 'above zero'],
            'less than none taken back' => [['return_percent' => -1], 'between 0 and 200'],
            'more than double taken back' => [['return_percent' => 201], 'between 0 and 200'],
            'no months' => [['months' => 0], 'between 1 and 120'],
            'more than ten years' => [['months' => 121], 'between 1 and 120'],
        ];
    }

    /** @param  array<string, mixed>  $terms */
    #[DataProvider('outOfRange')]
    public function test_a_value_out_of_range_is_refused(array $terms, string $why): void
    {
        $this->assertThrows(fn () => $this->save($terms), RuntimeException::class, $why);
        $this->assertSame(0, CustomerPointSetting::query()->count());
    }

    public function test_the_limits_themselves_are_accepted(): void
    {
        $this->save(['return_percent' => 0, 'months' => 1]);
        $this->save(['return_percent' => '200', 'months' => '120']);

        $this->assertSame(200, $this->settings()->on('2026-10-01')?->returnPercent);
        $this->assertSame(120, $this->settings()->on('2026-10-01')?->months);
    }

    public function test_every_company_reads_the_same_settings(): void
    {
        $this->save(['purchase_per_point' => 250_000]);

        $this->openCompany('other');
        $this->freshRequest();
        $this->assertSame(250_000, $this->settings()->on('2026-10-01')?->purchasePerPoint);

        $this->save(['purchase_per_point' => 300_000]);
        $this->openCompany('test');
        $this->freshRequest();
        $this->assertSame(300_000, $this->settings()->on('2026-10-01')?->purchasePerPoint);
    }

    public function test_a_saved_setting_cannot_be_changed_or_deleted(): void
    {
        $this->save();

        foreach (['update shared.customer_point_settings set months = 6', 'delete from shared.customer_point_settings', 'truncate shared.customer_point_settings'] as $sql) {
            // Each in a savepoint of its own: a refused statement ends the transaction it is in.
            $this->assertThrows(fn () => DB::transaction(fn () => DB::statement($sql)), QueryException::class, 'customer_point_settings is append-only');
        }
        $this->assertSame(12, CustomerPointSetting::query()->sole()->months);
    }
}
