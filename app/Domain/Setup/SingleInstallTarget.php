<?php

declare(strict_types=1);

namespace App\Domain\Setup;

use App\Domain\Setup\Contracts\InstallTarget;

/** One set of books: nothing to choose. */
final class SingleInstallTarget implements InstallTarget
{
    public function prepare(InstallOptions $options): void {}
}
