<?php

namespace App\Filament\Resources\Suppliers\Pages;

use App\Filament\Resources\Suppliers\SupplierPriceActions;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Models\Supplier;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;

class EditSupplier extends EditRecord
{
    protected static string $resource = SupplierResource::class;

    public function getSubheading(): ?string
    {
        $supplier = $this->getRecord();

        return $supplier instanceof Supplier ? $supplier->code : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            SupplierPriceActions::requestPrices(),
            DeleteAction::make()->label('Eliminar')
                ->modalDescription('El proveedor se oculta pero su historial se conserva. Puedes restaurarlo después.'),
            RestoreAction::make(),
        ];
    }
}
