<?php

declare(strict_types=1);

namespace App\Client\Domain\Companies;

use App\Client\Domain\Ops\Launch\LaunchReadiness;
use App\Client\Site\SiteSettings;
use App\Domain\Access\HakAkses;
use App\Domain\Access\MenuRegistry;
use App\Domain\Pengaturan\Preferensi;
use App\Domain\Shared\Format;
use App\Modules\ModuleRegistry;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The company open in this request, job or command. Opening one points the
 * connection's search path at its schema, then the shared one, so every
 * table read by its plain name is that company's; gives the cache a prefix
 * of the company's own; points the local and public disks at the company's
 * folders; and forgets what this process remembered of the company that was
 * open before (preferences, the module switches, the number formats).
 */
final class CompanyContext
{
    /**
     * The services that remember a company's data for the rest of a request (scoped bindings):
     * forgotten when another company opens. A new one of that kind joins this list.
     */
    public const REMEMBERED = [
        Preferensi::class, HakAkses::class, MenuRegistry::class, ModuleRegistry::class, SiteSettings::class, LaunchReadiness::class,
    ];

    private ?Company $current = null;

    /** @var array{prefix: string, local: string, public: string, url: string} what the installation had before any company was opened */
    private readonly array $base;

    public function __construct()
    {
        $this->base = [
            'prefix' => (string) config('cache.prefix'),
            'local' => (string) config('filesystems.disks.local.root'),
            'public' => (string) config('filesystems.disks.public.root'),
            'url' => rtrim((string) config('filesystems.disks.public.url'), '/'),
        ];
    }

    public function open(Company $company): void
    {
        $this->usePath(SharedSchema::searchPath($company->schema));
        $this->current = $company;
        $this->useCachePrefix($company->slug);
        $this->useDisks($company->storage_root);
        $this->forgetRemembered();
    }

    /** Nothing open: only the shared tables can be reached. */
    public function close(): void
    {
        $this->usePath(SharedSchema::searchPath(null));
        $this->current = null;
        $this->useCachePrefix(SharedSchema::NAME);
        $this->useDisks(null);
        $this->forgetRemembered();
    }

    public function current(): ?Company
    {
        return $this->current;
    }

    /** Run $callback with $company open, then reopen what was open before. */
    public function run(Company $company, callable $callback): mixed
    {
        $before = $this->current;
        if ($before?->is($company)) {
            return $callback($company);
        }
        $this->open($company);
        try {
            return $callback($company);
        } finally {
            $before === null ? $this->close() : $this->open($before);
        }
    }

    /**
     * Run $callback with only $company's tables on the search path, nothing
     * else of it opened: for reading another company's figures for a moment
     * (combined credit). The open company's tables are back afterwards.
     */
    public function readIn(Company $company, callable $callback): mixed
    {
        if ($this->current?->is($company)) {
            return $callback($company);
        }
        $this->usePath(SharedSchema::searchPath($company->schema));
        try {
            $result = $callback($company);
        } catch (Throwable $e) {
            $this->restorePath();

            throw $e;
        }
        $this->restorePath();

        return $result;
    }

    /** Back to the open company's tables; in a failed transaction the rollback puts them back itself. */
    private function restorePath(): void
    {
        try {
            $this->usePath(SharedSchema::searchPath($this->current?->schema));
        } catch (QueryException) {
            config(['database.connections.'.config('database.default').'.search_path' => SharedSchema::searchPath($this->current?->schema)]);
        }
    }

    private function usePath(string $path): void
    {
        $name = config('database.default');
        config(["database.connections.{$name}.search_path" => $path]);
        $connection = DB::connection();
        if ($connection instanceof CentralPostgresConnection) {
            $connection->useSearchPath($path);
        }
    }

    private function useCachePrefix(string $slug): void
    {
        config(['cache.prefix' => $this->base['prefix'].$slug.'_']);
        Cache::forgetDriver();
        app()->forgetInstance('cache.store');
    }

    /** A company with no storage root of its own keeps the folders a single-company installation used. */
    private function useDisks(?string $root): void
    {
        $root = $root === null ? null : trim($root, '/');
        config([
            'filesystems.disks.local.root' => $root === null ? $this->base['local'] : storage_path('app/'.$root.'/private'),
            'filesystems.disks.public.root' => $root === null ? $this->base['public'] : $this->base['public'].'/'.$root,
            'filesystems.disks.public.url' => $root === null ? $this->base['url'] : $this->base['url'].'/'.$root,
        ]);
        Storage::forgetDisk(['local', 'public']);
    }

    private function forgetRemembered(): void
    {
        foreach (self::REMEMBERED as $abstract) {
            app()->forgetInstance($abstract);
        }
        Format::forget();
        Format::forgetSymbol();
    }
}
