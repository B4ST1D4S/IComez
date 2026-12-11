<?php

namespace App\Filament\Resources\CatalogSources\Pages;

use App\Filament\Resources\CatalogSources\CatalogSourceResource;
use App\Filament\Resources\CatalogSources\SyncActions;
use App\Filament\Resources\Suppliers\SupplierPriceActions;
use App\Models\CatalogSource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditCatalogSource extends EditRecord
{
    protected static string $resource = CatalogSourceResource::class;

    public function getSubheading(): ?string
    {
        $source = $this->getRecord();

        return $source instanceof CatalogSource ? ($source->last_message ?? 'Aún no se ha sincronizado.') : null;
    }

    protected function getHeaderActions(): array
    {
        return [
            SyncActions::syncNow()->after(fn () => $this->redirect($this->getUrl(['record' => $this->getRecord()]), navigate: true)),
            SyncActions::applyReferencePricing(),
            SupplierPriceActions::requestPrices(),
            SyncActions::importFile()->after(fn () => $this->redirect($this->getUrl(['record' => $this->getRecord()]), navigate: true)),
            DeleteAction::make()->label('Eliminar')
                ->modalDescription('Deja de sincronizar. Los productos ya creados se conservan.'),
        ];
    }
}
