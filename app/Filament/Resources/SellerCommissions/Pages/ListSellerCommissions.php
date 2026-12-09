<?php

namespace App\Filament\Resources\SellerCommissions\Pages;

use App\Enums\CommissionStatus;
use App\Filament\Resources\SellerCommissions\SellerCommissionResource;
use App\Filament\Resources\Sellers\SellerResource;
use App\Models\SellerCommission;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ListSellerCommissions extends ListRecords
{
    protected static string $resource = SellerCommissionResource::class;

    protected ?string $subheading = 'Se causan solas cuando el pedido se completa (entregado y pagado) y se anulan si se cancela. Aquí solo registras el pago.';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('sellers')->label('Vendedores')->icon(Heroicon::OutlinedUserGroup)->color('gray')->url(SellerResource::getUrl()),
            Action::make('exportAll')->label('Exportar pestaña')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->action(fn () => SellerCommissionResource::export(($this->getFilteredTableQuery()?->with(['order', 'seller'])->limit(10000)->get() ?? new Collection)->whereInstanceOf(SellerCommission::class))),
        ];
    }

    public function getTabs(): array
    {
        $status = fn (CommissionStatus $status) => fn (Builder $query) => $query->where('status', $status->value);

        return [
            'earned' => Tab::make('Por pagar')->modifyQueryUsing($status(CommissionStatus::Earned))->icon(Heroicon::OutlinedBanknotes),
            'pending' => Tab::make('Pedidos en curso')->modifyQueryUsing($status(CommissionStatus::Pending)),
            'paid' => Tab::make('Pagadas')->modifyQueryUsing($status(CommissionStatus::Paid)),
            'cancelled' => Tab::make('Anuladas')->modifyQueryUsing($status(CommissionStatus::Cancelled)),
            'all' => Tab::make('Todas'),
        ];
    }
}
