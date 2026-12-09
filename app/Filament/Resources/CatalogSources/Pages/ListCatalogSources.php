<?php

namespace App\Filament\Resources\CatalogSources\Pages;

use App\Filament\Resources\CatalogSources\CatalogSourceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCatalogSources extends ListRecords
{
    protected static string $resource = CatalogSourceResource::class;

    protected ?string $subheading = 'Catálogos en línea autorizados: IComez crea los productos una vez y luego mantiene al día costos y disponibilidad.';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Agregar catálogo'),
        ];
    }
}
