<?php

namespace App\Filament\Resources\Sellers\Pages;

use App\Filament\Pages\CommercialSettings;
use App\Filament\Resources\SellerCommissions\SellerCommissionResource;
use App\Filament\Resources\Sellers\SellerResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListSellers extends ListRecords
{
    protected static string $resource = SellerResource::class;

    protected ?string $subheading = 'Cada vendedor tiene su enlace: lo que se compra después de entrar por él (o lo que el vendedor pide con su sesión) queda a su nombre y genera su comisión sola.';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('commissions')->label('Comisiones')->icon(Heroicon::OutlinedBanknotes)->color('gray')
                ->url(SellerCommissionResource::getUrl())
                ->visible(fn () => SellerCommissionResource::canViewAny()),
            Action::make('settings')->label('% general y duración del enlace')->icon(Heroicon::OutlinedAdjustmentsHorizontal)->color('gray')
                ->url(CommercialSettings::getUrl())
                ->visible(fn () => CommercialSettings::canAccess()),
        ];
    }
}
