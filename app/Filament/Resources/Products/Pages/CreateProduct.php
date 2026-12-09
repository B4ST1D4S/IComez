<?php

namespace App\Filament\Resources\Products\Pages;

use App\Domain\Catalog\Actions\CreateQuickProduct;
use App\Domain\Catalog\CatalogRuleException;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Products\Schemas\QuickProductForm;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

/**
 * Carga rápida: usa CreateQuickProduct para crear producto + variante + oferta.
 */
class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected static ?string $title = 'Nuevo producto';

    public function form(Schema $schema): Schema
    {
        return QuickProductForm::configure($schema);
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(CreateQuickProduct::class)->handle($data, auth()->user());
        } catch (CatalogRuleException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();

            throw (new Halt)->rollBackDatabaseTransaction();
        }
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Producto creado. Revisa el precio y publícalo cuando esté listo.';
    }
}
