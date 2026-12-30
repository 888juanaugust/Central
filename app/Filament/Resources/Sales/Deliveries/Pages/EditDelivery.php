<?php

declare(strict_types=1);

namespace App\Filament\Resources\Sales\Deliveries\Pages;

use App\Filament\Resources\Sales\Deliveries\DeliveryResource;
use App\Filament\Support\EditDocument;

class EditDelivery extends EditDocument
{
    protected static string $resource = DeliveryResource::class;

    /** The fulfilment queue opens the delivery it made here, so a save ends the work: back to the list, as after creating one. */
    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
