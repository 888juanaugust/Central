<?php

declare(strict_types=1);

namespace App\Filament\Resources\Purchasing\Vendors\Pages;

use App\Filament\Resources\Purchasing\Vendors\VendorResource;
use App\Filament\Support\MasterImportActions;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListVendors extends ListRecords
{
    protected static string $resource = VendorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('New vendor')),
            ...MasterImportActions::make('vendors', 'vendors-template.xlsx'),
        ];
    }
}
