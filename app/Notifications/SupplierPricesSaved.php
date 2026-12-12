<?php

namespace App\Notifications;

use App\Filament\Resources\CatalogChanges\CatalogChangeResource;
use App\Models\Supplier;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Notifications\Notification;

/**
 * Aviso en la campana del panel: un proveedor guardó costos en su hoja de precios. Lleva a
 * «Novedades del catálogo» → «Del proveedor» para revisarlos.
 */
class SupplierPricesSaved extends Notification
{
    public function __construct(public Supplier $supplier, public int $saved) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        $products = $this->saved === 1 ? '1 producto' : "{$this->saved} productos";

        return FilamentNotification::make()
            ->title("{$this->supplier->name} registró precios")
            ->body("Actualizó {$products} en su hoja de precios. Revísalos antes de publicar.")
            ->icon('heroicon-o-currency-dollar')
            ->iconColor('warning')
            ->actions([
                Action::make('review')->label('Revisar')->button()->markAsRead()
                    ->url(CatalogChangeResource::getUrl(parameters: ['tab' => 'supplier'], panel: 'admin')),
            ])
            ->getDatabaseMessage();
    }
}
