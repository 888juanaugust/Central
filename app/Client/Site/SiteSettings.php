<?php

declare(strict_types=1);

namespace App\Client\Site;

use App\Client\Models\SiteSetting;
use App\Domain\Audit\Auditor;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The Owner's overrides of the public site's copy, keyed like config/site.php
 * ("contact.phone", "tagline", "partners"). A stored key wins over the
 * config; a key stored above the one asked for is dug into, so "legal.nib"
 * answers from a stored "legal" as well. A bilingual text (a pair in the
 * config) is stored a language at a time: only the language that differs
 * from the config's is kept, so the other goes on following the config when
 * it changes. Every change is audited with the value before and after.
 * Read once per request.
 */
class SiteSettings
{
    /** @var array<string, mixed>|null */
    private ?array $stored = null;

    public function value(string $key): mixed
    {
        $stored = $this->all();
        if (array_key_exists($key, $stored)) {
            return $this->whole($stored[$key], config("site.{$key}"));
        }
        $parts = explode('.', $key);
        for ($i = count($parts) - 1; $i > 0; $i--) {
            $parent = implode('.', array_slice($parts, 0, $i));
            if (array_key_exists($parent, $stored) && is_array($stored[$parent])) {
                $rest = implode('.', array_slice($parts, $i));

                return Arr::has($stored[$parent], $rest) ? Arr::get($stored[$parent], $rest) : null;
            }
        }

        return null;
    }

    /**
     * Stores what of a value is the Owner's own, or forgets the key when nothing is: the value is the config's,
     * or blank. The change is audited when what the site says changed; tidying what is kept is not a change.
     */
    public function set(string $key, mixed $value, ?User $actor = null): void
    {
        $default = config("site.{$key}");
        $before = $this->value($key) ?? $default;
        $keep = $this->kept($value, $default);
        $after = $keep === null ? $default : $this->whole($keep, $default);
        $changed = ! self::same($before, $after);
        $stored = $this->all();

        if ($keep === null) {
            if (! array_key_exists($key, $stored)) {
                return;
            }
            SiteSetting::query()->whereKey($key)->delete();
        } elseif (array_key_exists($key, $stored) && self::same($stored[$key], $keep)) {
            return;
        } else {
            // Tidying keeps who last changed the text and when.
            $stamp = $changed ? ['updated_by' => $actor?->id ?? auth()->id(), 'updated_at' => now()] : [];
            SiteSetting::query()->updateOrCreate(['key' => $key], ['value' => $keep] + $stamp);
        }
        if ($changed) {
            Auditor::log('site_setting_changed', null, $key, ['key' => $key, 'before' => $before, 'after' => $after]);
        }
        $this->stored = null;
    }

    /** @param  array<string, mixed>  $values */
    public function setMany(array $values, ?User $actor = null): void
    {
        DB::transaction(function () use ($values, $actor): void {
            foreach ($values as $key => $value) {
                $this->set($key, $value, $actor);
            }
        });
    }

    public function lastChangedAt(): ?CarbonInterface
    {
        try {
            $max = SiteSetting::query()->max('updated_at');
        } catch (Throwable) {
            return null; // no database yet
        }

        return $max ? Carbon::parse($max) : null;
    }

    public function forget(): void
    {
        $this->stored = null;
    }

    /**
     * What of a value is worth storing: nothing (null) when it is the config's own or blank; of a bilingual
     * text, the languages that are neither blank nor the config's.
     */
    private function kept(mixed $value, mixed $default): mixed
    {
        if (Copy::isPair($default) && is_array($value)) {
            $sides = [];
            foreach (Copy::LANGUAGES as $language) {
                $side = $value[$language] ?? null;
                if (! self::blank($side) && ! self::same($side, $default[$language] ?? null)) {
                    $sides[$language] = $side;
                }
            }

            return $sides === [] ? null : $sides;
        }

        return $value === null || $value === '' || self::same($value, $default) ? null : $value;
    }

    /** A stored value as the site reads it: a bilingual text takes the language that is not stored from the config. */
    private function whole(mixed $stored, mixed $default): mixed
    {
        if (! Copy::isPair($default) || ! is_array($stored)) {
            return $stored;
        }
        $sides = array_filter(array_intersect_key($stored, array_flip(Copy::LANGUAGES)), fn (mixed $side): bool => ! self::blank($side));

        return array_replace($default, $sides);
    }

    private static function blank(mixed $side): bool
    {
        return $side === null || $side === '' || $side === [];
    }

    /** The same value: the column keeps a record's fields in its own order, so the order of named fields does not count. */
    private static function same(mixed $one, mixed $other): bool
    {
        return json_encode(self::ordered($one)) === json_encode(self::ordered($other));
    }

    private static function ordered(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $value = array_map(self::ordered(...), $value);
        if (! array_is_list($value)) {
            ksort($value);
        }

        return $value;
    }

    /** @return array<string, mixed> */
    private function all(): array
    {
        if ($this->stored === null) {
            try {
                $this->stored = SiteSetting::query()->pluck('value', 'key')->all();
            } catch (Throwable) {
                $this->stored = []; // no database yet (the config is read while booting)
            }
        }

        return $this->stored;
    }
}
