<?php

declare(strict_types=1);

use App\Client\Models\SiteSetting;
use App\Client\Site\Copy;
use App\Client\Site\SiteSettings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * A bilingual text of the public site is now saved a language at a time. Before, the Website
 * screen saved both languages whenever one was changed, so the untouched language stopped
 * following the site's own copy. Each text saved that way is saved again here, which keeps only
 * the language that differs from the site's own. What the site says does not change, so nothing
 * goes to the activity log.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('site_settings')) {
            return;
        }
        $settings = app(SiteSettings::class);
        $settings->forget();

        foreach (SiteSetting::query()->pluck('key') as $key) {
            if (Copy::isPair(config("site.{$key}"))) {
                $settings->set($key, $settings->value($key));
            }
        }
    }

    public function down(): void
    {
        // Both ways of saving read the same; nothing is put back.
    }
};
