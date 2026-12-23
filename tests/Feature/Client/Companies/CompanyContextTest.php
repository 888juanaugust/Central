<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Companies;

use App\Client\Domain\Companies\Company;
use App\Client\Domain\Companies\CompanyContext;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Pengaturan\PreferensiKey;
use App\Models\Inventory\Item;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class CompanyContextTest extends TestCase
{
    private function context(): CompanyContext
    {
        return app(CompanyContext::class);
    }

    private function other(): Company
    {
        return Company::query()->where('slug', 'other')->firstOrFail();
    }

    public function test_an_item_made_in_one_company_is_not_in_another(): void
    {
        $this->seed();
        $this->sampleItem();
        $made = Item::query()->count();
        $this->assertSame(1, $made);

        $this->context()->run($this->other(), function () {
            $this->assertSame(0, Item::query()->count());
            $this->assertSame('company_other', DB::scalar('select current_schema()'));
        });

        $this->assertSame($made, Item::query()->count());
        $this->assertSame('company_test', DB::scalar('select current_schema()'));
    }

    public function test_preferences_are_per_company(): void
    {
        app(Preferensi::class)->set(PreferensiKey::CompanyName, 'PT Satu');

        $this->context()->run($this->other(), function () {
            $this->assertNotSame('PT Satu', app(Preferensi::class)->get(PreferensiKey::CompanyName));
            app(Preferensi::class)->set(PreferensiKey::CompanyName, 'PT Dua');
        });

        $this->assertSame('PT Satu', app(Preferensi::class)->get(PreferensiKey::CompanyName));
    }

    public function test_cache_is_per_company(): void
    {
        Cache::forever('central.probe', 'test');

        $this->context()->run($this->other(), fn () => $this->assertNull(Cache::get('central.probe')));
    }

    public function test_files_are_per_company(): void
    {
        $this->context()->run($this->other(), function () {
            Storage::disk('local')->put('probe/other.txt', 'other');
            $this->assertStringEndsWith('companies/other/private', (string) config('filesystems.disks.local.root'));
            $this->assertStringEndsWith('/storage/companies/other', (string) config('filesystems.disks.public.url'));
        });

        $this->assertFalse(Storage::disk('local')->exists('probe/other.txt'));
        $this->assertSame(storage_path('app/private'), config('filesystems.disks.local.root'));

        $this->context()->run($this->other(), fn () => Storage::disk('local')->deleteDirectory('probe'));
    }

    public function test_temporary_uploads_share_one_disk(): void
    {
        $this->assertSame('livewire-tmp', config('livewire.temporary_file_upload.disk'));
        $root = config('filesystems.disks.livewire-tmp.root');

        $this->context()->run($this->other(), fn () => $this->assertSame($root, config('filesystems.disks.livewire-tmp.root')));
    }

    public function test_run_restores_the_company_that_was_open(): void
    {
        $test = $this->context()->current();

        $this->context()->run($this->other(), fn () => $this->assertSame('other', $this->context()->current()?->slug));

        $this->assertTrue($test?->is($this->context()->current()));
    }
}
