<?php

namespace App\Filament\Resources\Customers\Pages;

use App\Filament\Resources\Customers\CustomerResource;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;

class ManageCustomers extends ManageRecords
{
    protected static string $resource = CustomerResource::class;

    protected ?string $subheading = 'Los registrados en la tienda pueden recibir bonos de descuento; «Novedades» indica quién aceptó recibir promociones.';

    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Todos')->icon(Heroicon::OutlinedUsers),
            'registered' => Tab::make('Registrados en la tienda')->icon(Heroicon::OutlinedUserCircle)
                ->modifyQueryUsing(fn (Builder $query) => $query->whereHas('user')),
            'marketing' => Tab::make('Aceptan novedades')->icon(Heroicon::OutlinedMegaphone)
                ->modifyQueryUsing(fn (Builder $query) => $query->whereNotNull('marketing_consent_at')),
        ];
    }
}
