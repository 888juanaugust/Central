<?php

declare(strict_types=1);

use App\Client\Models\SiteSetting;
use App\Client\Site\SiteSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * The public site names two kinds of buyer, parts shops and distributors. A text saved on the
 * Website screen before that still carries the old wording: a pair is saved whole, so a summary
 * or a profile changed in one language kept the other as it stood then. The saved summary and
 * profile lose the old phrases here. A text that then reads as the site's own is no longer
 * saved, and a sentence the Owner wrote is left as it is. Each change goes to the activity log
 * with the text before and after.
 */
return new class extends Migration
{
    /** The old wording, and what the site says now. */
    private const PHRASES = [
        'bengkel, toko sparepart, dan distributor' => 'toko sparepart dan distributor',
        'yang paling sering dibutuhkan bengkel' => 'yang paling sering dicari',
        'workshops, parts shops and distributors' => 'parts shops and distributors',
        'the categories workshops need most often' => 'the categories asked for most often',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('site_settings')) {
            return;
        }
        $settings = app(SiteSettings::class);
        $settings->forget();

        foreach (SiteSetting::query()->whereIn('key', ['summary', 'profile'])->get() as $saved) {
            $after = $this->reword($saved->value);
            if ($after === $saved->value) {
                continue;
            }
            // The column keeps a pair's sides in its own order: a text equal to the site's own is handed over as the site's own.
            $own = config("site.{$saved->key}");
            $settings->set($saved->key, $after == $own ? $own : $after);
        }
    }

    public function down(): void
    {
        // The wording before is in the activity log; nothing is put back.
    }

    private function reword(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map(fn (mixed $part): mixed => $this->reword($part), $value);
        }

        return is_string($value) ? strtr($value, self::PHRASES) : $value;
    }
};
