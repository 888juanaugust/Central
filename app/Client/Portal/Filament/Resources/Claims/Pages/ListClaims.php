<?php

declare(strict_types=1);

namespace App\Client\Portal\Filament\Resources\Claims\Pages;

use App\Client\Portal\Filament\Resources\Claims\ClaimResource;
use Filament\Resources\Pages\ListRecords;

class ListClaims extends ListRecords
{
    protected static string $resource = ClaimResource::class;
}
