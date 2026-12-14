<?php

namespace App\Filament\Resources\SupplierDispatches\Pages;

use App\Filament\Resources\SupplierDispatches\SupplierDispatchResource;
use App\Filament\Support\Fields;
use App\Models\SupplierDispatch;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ListSupplierDispatches extends ListRecords
{
    protected static string $resource = SupplierDispatchResource::class;

    public function getSubheading(): ?string
    {
        $owed = SupplierDispatch::query()->where('status', 'delivered')->whereNull('settled_at')->get()
            ->sum(fn (SupplierDispatch $dispatch) => $dispatch->amountForIcomez());

        return 'Se crean solas con el pedido y el proveedor las mueve desde su enlace. Lo que los proveedores ya cobraron y aún no te han pagado: '.Fields::cop($owed).'.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportAll')->label('Exportar pestaña')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->action(fn () => SupplierDispatchResource::export(($this->getFilteredTableQuery()?->with(['order', 'supplier'])->limit(10000)->get() ?? new Collection)->whereInstanceOf(SupplierDispatch::class))),
        ];
    }

    public function getTabs(): array
    {
        $in = fn (array $statuses) => fn (Builder $query) => $query->whereIn('status', $statuses);
        $count = fn (\Closure $scope) => SupplierDispatch::query()->where($scope)->count() ?: null;
        $toPay = fn (Builder $query) => $query->where('status', 'delivered')->whereNull('settled_at');
        $paid = fn (Builder $query) => $query->whereNotNull('settled_at');
        // El proveedor dijo «Ya transferí»: falta confirmar con «Pagadas por el proveedor».
        $reported = fn (Builder $query) => $query->where('status', 'delivered')->whereNull('settled_at')->whereNotNull('payment_reported_at');

        return [
            'open' => Tab::make('Por despachar')->modifyQueryUsing($in(['pending', 'accepted']))->badge($count($in(['pending', 'accepted'])))->badgeColor('warning'),
            'dispatched' => Tab::make('Despachadas')->modifyQueryUsing($in(['dispatched']))->badge($count($in(['dispatched']))),
            'incident' => Tab::make('Novedad')->modifyQueryUsing($in(['incident']))->badge($count($in(['incident'])))->badgeColor('danger'),
            'to_pay' => Tab::make('Entregadas por pagar')->icon(Heroicon::OutlinedBanknotes)->modifyQueryUsing($toPay)->badge($count($toPay))->badgeColor('warning'),
            'reported' => Tab::make('Pago reportado')->icon(Heroicon::OutlinedInboxArrowDown)->modifyQueryUsing($reported)->badge($count($reported))->badgeColor('success'),
            'paid' => Tab::make('Pagadas')->modifyQueryUsing($paid),
            'returned' => Tab::make('Devueltas')->modifyQueryUsing($in(['returned', 'rejected', 'cancelled'])),
            'all' => Tab::make('Todas'),
        ];
    }
}
