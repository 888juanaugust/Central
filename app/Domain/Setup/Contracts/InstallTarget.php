<?php

declare(strict_types=1);

namespace App\Domain\Setup\Contracts;

use App\Domain\Setup\InstallOptions;

/**
 * Where an install writes, once the migrations have run. The base writes to
 * the one set of books the connection reaches; a layer that keeps several
 * (Central's companies) opens, or first creates, the one to install into.
 */
interface InstallTarget
{
    public function prepare(InstallOptions $options): void;
}
