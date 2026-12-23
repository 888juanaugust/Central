<?php

declare(strict_types=1);

namespace App\Client\Domain\Ops\Backup;

use Illuminate\Filesystem\Filesystem;
use PharData;
use RuntimeException;
use Symfony\Component\Finder\Finder;

/**
 * The files a database restore cannot bring back: storage/app/private holds
 * the supplier price-list files kept for ever and the tax filings as they
 * went out, the home company's; every other company keeps its own under
 * storage/app/companies/<slug>/private, archived under `_companies/<slug>/`
 * and put back there. An uncompressed tar through PharData, so restoring
 * needs nothing but PHP; the cipher is what makes it unreadable, not gzip.
 */
class FileArchiver
{
    /** Where the other companies' files sit inside an archive. */
    public const COMPANIES = '_companies';

    public function __construct(private readonly string $root, private readonly ?string $companiesRoot = null) {}

    public static function fromConfig(): self
    {
        return new self((string) config('ops.backup.files_root'), config('ops.backup.companies_root'));
    }

    public function hasAnything(): bool
    {
        foreach ($this->sources() as $dir) {
            if (Finder::create()->files()->in($dir)->hasResults()) {
                return true;
            }
        }

        return false;
    }

    /** Returns the number of files archived; an archive of nothing is refused. */
    public function archiveTo(string $path): int
    {
        $sources = $this->sources();
        if ($sources === []) {
            throw new RuntimeException(__('Nothing to archive: :root does not exist.', ['root' => $this->root]));
        }
        @unlink($path);
        $archive = new PharData($path);
        $count = 0;
        foreach ($sources as $prefix => $dir) {
            foreach (Finder::create()->files()->in($dir)->sortByName() as $file) {
                $archive->addFile($file->getRealPath(), $prefix.$file->getRelativePathname());
                $count++;
            }
        }
        if ($count === 0) {
            @unlink($path);
            throw new RuntimeException(__('Refusing to write an archive with no files in it.'));
        }

        return $count;
    }

    /** Unpacks over a directory, overwriting: a restore is one moment in time, not a merge of two. */
    public function extractTo(string $archivePath, string $destination): void
    {
        if (! is_dir($destination) && ! mkdir($destination, 0755, true) && ! is_dir($destination)) {
            throw new RuntimeException(__('Could not create :destination.', ['destination' => $destination]));
        }
        (new PharData($archivePath))->extractTo($destination, null, true);

        $companies = $destination.'/'.self::COMPANIES;
        if ($this->companiesRoot === null || ! is_dir($companies)) {
            return;
        }
        foreach (glob($companies.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (! (new Filesystem)->copyDirectory($dir, $this->companiesRoot.'/'.basename($dir).'/private')) {
                throw new RuntimeException(__('Could not create :destination.', ['destination' => $this->companiesRoot.'/'.basename($dir).'/private']));
            }
        }
        (new Filesystem)->deleteDirectory($companies);
    }

    /** @return array<string, string> archive prefix => folder, the home company's first */
    private function sources(): array
    {
        $sources = is_dir($this->root) ? ['' => $this->root] : [];
        foreach ($this->companiesRoot === null ? [] : (glob($this->companiesRoot.'/*/private', GLOB_ONLYDIR) ?: []) as $dir) {
            $sources[self::COMPANIES.'/'.basename(dirname($dir)).'/'] = $dir;
        }

        return $sources;
    }
}
