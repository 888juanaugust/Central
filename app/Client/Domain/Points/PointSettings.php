<?php

declare(strict_types=1);

namespace App\Client\Domain\Points;

use App\Client\Domain\Companies\Company;
use App\Client\Domain\Companies\CompanyContext;
use App\Client\Models\CustomerPointSetting;
use App\Domain\Audit\Auditor;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The Owner's settings for customer points, one set for every company. Each
 * change starts on a date, today or later, and the earlier ones are kept, so
 * a document reads the settings in force on its own date whenever it is
 * entered. The latest change counts from its date on: it replaces every
 * planned change that starts on that date or after it. Read once per request.
 */
final class PointSettings
{
    /** What became of a change: still to come, in force today, over, or replaced by a later one before its day was out. */
    public const PLANNED = 'planned';

    public const IN_FORCE = 'in_force';

    public const ENDED = 'ended';

    public const REPLACED = 'replaced';

    /** @var list<PointTerms>|null every change, the latest first */
    private ?array $changes = null;

    /** The settings in force on a date; null before the first one. */
    public function on(CarbonInterface|string $date): ?PointTerms
    {
        $day = self::day($date);
        foreach ($this->changes() as $terms) {
            if ($terms->startsOn->toDateString() <= $day) {
                return $terms;
            }
        }

        return null;
    }

    public function isOn(CarbonInterface|string|null $date = null): bool
    {
        return $this->on($date ?? today())->enabled ?? false;
    }

    /** The day points were first switched on, or will be: nothing dated before it ever earns. */
    public function startedOn(): ?CarbonImmutable
    {
        foreach ($this->byStart() as $terms) {
            if ($this->isOn($terms->startsOn)) {
                return $terms->startsOn;
            }
        }

        return null;
    }

    /** @return list<PointTerms> the changes still to come that no later change has replaced, soonest first */
    public function planned(): array
    {
        $today = self::day(today());

        return array_values(array_filter(
            $this->byStart(),
            fn (PointTerms $terms): bool => $terms->startsOn->toDateString() > $today && $this->on($terms->startsOn) === $terms,
        ));
    }

    /** @return Collection<int, array{setting: CustomerPointSetting, state: string}> every change ever saved, the latest first */
    public function history(): Collection
    {
        $today = self::day(today());
        $soonest = null; // the earliest start among the changes saved later

        return CustomerPointSetting::query()->with('creator')->orderByDesc('id')->get()->toBase()->map(function (CustomerPointSetting $setting) use ($today, &$soonest): array {
            $start = $setting->starts_on->toDateString();
            $state = match (true) {
                $soonest !== null && $soonest <= $start => self::REPLACED,
                $start > $today => self::PLANNED,
                $soonest !== null && $soonest <= $today => self::ENDED,
                default => self::IN_FORCE,
            };
            $soonest = $soonest === null ? $start : min($soonest, $start);

            return ['setting' => $setting, 'state' => $state];
        });
    }

    /**
     * Saves a change that starts today or later. Only the Owner's; the activity log holds what was in force on that date and what is now.
     * In every company the invoices it reaches, those of today already settled among them, get the points it gives.
     *
     * @param  array{starts_on: CarbonInterface|string, enabled: mixed, purchase_per_point: mixed, value_per_point: mixed, return_percent: mixed, months: mixed}  $terms
     */
    public function save(array $terms, User $by): CustomerPointSetting
    {
        if (! $by->isAdministrator()) {
            throw new RuntimeException(__('Only an administrator changes the customer points settings.'));
        }
        $startsOn = self::day($terms['starts_on']);
        if ($startsOn < self::day(today())) {
            throw new RuntimeException(__('A change of the points settings starts today or later.'));
        }
        $enabled = (bool) $terms['enabled'];
        $purchase = self::amount($terms['purchase_per_point']);
        $value = self::amount($terms['value_per_point']);
        if ($enabled && ($purchase === null || $value === null)) {
            throw new RuntimeException(__('Fill in the purchases for one point and what one point is worth before points are switched on.'));
        }
        $percent = self::whole($terms['return_percent'], 0, 200) ?? throw new RuntimeException(__('The points taken back on a return are between 0 and 200 percent.'));
        $months = self::whole($terms['months'], 1, 120) ?? throw new RuntimeException(__('Points last between 1 and 120 months.'));

        return DB::transaction(function () use ($startsOn, $enabled, $purchase, $value, $percent, $months, $by): CustomerPointSetting {
            $this->changes = null;
            $before = $this->on($startsOn);
            $setting = CustomerPointSetting::query()->create([
                'starts_on' => $startsOn, 'enabled' => $enabled, 'purchase_per_point' => $purchase, 'value_per_point' => $value,
                'return_percent' => $percent, 'months' => $months, 'created_by' => $by->getKey(),
            ]);
            $this->changes = null;
            Auditor::log('point_settings_changed', null, null, ['before' => $before?->toArray() ?? [], 'after' => PointTerms::of($setting)->toArray()], userId: (int) $by->getKey());
            foreach (Company::query()->where('is_active', true)->orderBy('id')->get() as $company) {
                app(CompanyContext::class)->run($company, fn () => app(InvoicePoints::class)->refreshSince($setting->starts_on));
            }

            return $setting;
        });
    }

    /** @return list<PointTerms> */
    private function changes(): array
    {
        return $this->changes ??= array_values(CustomerPointSetting::query()->orderByDesc('id')->get()->map(fn (CustomerPointSetting $setting): PointTerms => PointTerms::of($setting))->all());
    }

    /** @return list<PointTerms> the soonest start first */
    private function byStart(): array
    {
        $changes = $this->changes();
        usort($changes, fn (PointTerms $a, PointTerms $b): int => $a->startsOn <=> $b->startsOn);

        return $changes;
    }

    private static function day(CarbonInterface|string $date): string
    {
        return ($date instanceof CarbonInterface ? $date : CarbonImmutable::parse($date))->toDateString();
    }

    /** An amount left empty is none; any other is whole rupiah above zero, never a text cut short ("100.000" is not 100). */
    private static function amount(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return self::whole($value, 1, PHP_INT_MAX) ?? throw new RuntimeException(__('An amount for points is whole rupiah above zero.'));
    }

    private static function whole(mixed $value, int $from, int $to): ?int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $from, 'max_range' => $to]]);

        return $number === false ? null : $number;
    }
}
