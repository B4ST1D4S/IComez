<?php

namespace App\Filament\Resources\Suppliers\Pages;

use App\Filament\Resources\Suppliers\SupplierPriceActions;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Models\Supplier;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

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
            Action::make('responses')->label('Lo que registró')->icon(Heroicon::OutlinedClipboardDocumentList)->color('gray')
                ->visible(fn () => auth()->user()?->can('offers.view_costs') ?? false)
                ->url(fn () => SupplierResource::getUrl('responses', ['record' => $this->getRecord()])),
            SupplierPriceActions::requestPrices(),
            DeleteAction::make()->label('Eliminar')
                ->modalDescription('El proveedor se oculta pero su historial se conserva. Puedes restaurarlo después.'),
            RestoreAction::make(),
        ];
    }
}
