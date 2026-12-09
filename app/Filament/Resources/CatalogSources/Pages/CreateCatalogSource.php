<?php

namespace App\Filament\Resources\CatalogSources\Pages;

use App\Filament\Resources\CatalogSources\CatalogSourceResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCatalogSource extends CreateRecord
{
    protected static string $resource = CatalogSourceResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
