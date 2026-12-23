<?php

declare(strict_types=1);

namespace App\Client\Modules;

use App\Client\Screens\CentralScreen;
use App\Modules\BaseModule;

/**
 * Several companies in one Central: the Companies screen, where the Owner
 * creates a company and assigns staff to it. The schemas, the choice of
 * company and the work run per company are wired by the companies service
 * provider. Always on.
 */
final class CompaniesModule extends BaseModule
{
    public static function key(): string
    {
        return 'central-companies';
    }

    public static function menuKeys(): array
    {
        return [CentralScreen::Companies];
    }
}
