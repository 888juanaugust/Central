<?php

declare(strict_types=1);

namespace Tests\Feature\Client\Ops;

use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class KeptFilePermissionsTest extends TestCase
{
    public function test_a_private_kept_file_and_its_folder_are_open_to_the_group_only(): void
    {
        $disk = Storage::disk('local');
        $folder = 'permission-check-'.bin2hex(random_bytes(4));
        $disk->put($folder.'/list.xlsx', 'rows', 'private');

        try {
            clearstatcache();
            $file = fileperms($disk->path($folder.'/list.xlsx')) & 0777;
            $dir = fileperms($disk->path($folder)) & 0777;

            $this->assertSame(0040, $file & 0040, 'the group (the app user, for backups) reads the file');
            $this->assertSame(0050, $dir & 0050, 'the group opens the folder');
            $this->assertSame(0, $file & 0007, 'no other account reads the file');
            $this->assertSame(0, $dir & 0007, 'no other account opens the folder');
        } finally {
            $disk->deleteDirectory($folder);
        }
    }
}
