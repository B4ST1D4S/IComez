<?php

namespace App\Filament\Resources\CustomerBonuses\Pages;

use App\Filament\Resources\CustomerBonuses\CustomerBonusResource;
use App\Filament\Resources\Customers\CustomerResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;

class ManageCustomerBonuses extends ManageRecords
{
    protected static string $resource = CustomerBonusResource::class;

    protected ?string $subheading = 'Bonos de descuento entregados a clientes registrados. Se dan desde Clientes con el botón «Dar bono».';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('customers')->label('Dar bonos a clientes')->icon(Heroicon::OutlinedGift)
                ->url(CustomerResource::getUrl('index', ['tab' => 'registered'])),
        ];
    }
}
