<?php

namespace App\Filament\Resources\ShippingZones\Pages;

use App\Filament\Resources\ShippingZones\ShippingZoneResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageShippingZones extends ManageRecords
{
    protected static string $resource = ShippingZoneResource::class;

    protected ?string $subheading = 'Cali y alrededores. Define la tarifa de cada zona y actívala para que aparezca en el checkout.';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
