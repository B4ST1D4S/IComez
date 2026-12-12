<?php

namespace App\Filament\Resources\CatalogChanges\Pages;

use App\Enums\CatalogChangeType;
use App\Filament\Resources\CatalogChanges\CatalogChangeResource;
use App\Filament\Resources\CatalogSourceItems\CatalogSourceItemResource;
use App\Models\CatalogChange;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ListCatalogChanges extends ListRecords
{
    protected static string $resource = CatalogChangeResource::class;

    protected ?string $subheading = 'Lo que cambió en cada sincronización, producto por producto. Revisa, aplica el precio sugerido en lote o exporta a Excel.';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('supplierItems')->label('Productos del proveedor')->icon(Heroicon::OutlinedRectangleStack)->color('gray')
                ->url(CatalogSourceItemResource::getUrl()),
            Action::make('exportAll')->label('Exportar pestaña')->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->action(fn () => CatalogChangeResource::export(($this->getFilteredTableQuery()?->with(['product.defaultVariant.offers', 'product.organization', 'product.category.parent'])->limit(5000)->get() ?? new Collection)->whereInstanceOf(CatalogChange::class))),
        ];
    }

    public function getTabs(): array
    {
        $tab = fn (string $label, ?\Closure $query = null, ?int $badge = null) => Tab::make($label)
            ->modifyQueryUsing($query ?? fn (Builder $query) => $query)
            ->badge($badge > 0 ? $badge : null);

        $pending = fn (array $types) => CatalogChange::query()->whereNull('reviewed_at')->whereIn('type', array_map(fn (CatalogChangeType $type) => $type->value, $types))->count();
        $ofType = fn (array $types) => fn (Builder $query) => $query->whereIn('type', array_map(fn (CatalogChangeType $type) => $type->value, $types));

        return [
            'pending' => $tab('Sin revisar', fn (Builder $query) => $query->whereNull('reviewed_at')->where('type', '!=', CatalogChangeType::Discovered->value))
                ->icon(Heroicon::OutlinedInboxStack),
            'supplier' => $tab('Del proveedor', $ofType([CatalogChangeType::SupplierUpdate]), $pending([CatalogChangeType::SupplierUpdate]))->badgeColor('warning'),
            'cost_up' => $tab('Subió el costo', $ofType([CatalogChangeType::CostUp]), $pending([CatalogChangeType::CostUp]))->badgeColor('danger'),
            'cost_down' => $tab('Bajó el costo', $ofType([CatalogChangeType::CostDown]), $pending([CatalogChangeType::CostDown]))->badgeColor('success'),
            'created' => $tab('Nuevos en IComez', $ofType([CatalogChangeType::Created]), $pending([CatalogChangeType::Created])),
            'stock' => $tab('Agotados y de vuelta', $ofType([CatalogChangeType::OutOfStock, CatalogChangeType::BackInStock]), $pending([CatalogChangeType::OutOfStock, CatalogChangeType::BackInStock])),
            'discovered' => $tab('Nuevos en el proveedor', $ofType([CatalogChangeType::Discovered]), $pending([CatalogChangeType::Discovered]))->badgeColor('info'),
            'all' => $tab('Todas'),
        ];
    }
}
