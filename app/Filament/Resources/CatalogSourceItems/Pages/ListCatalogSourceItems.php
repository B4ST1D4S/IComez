<?php

namespace App\Filament\Resources\CatalogSourceItems\Pages;

use App\Enums\CatalogChangeType;
use App\Filament\Resources\CatalogChanges\CatalogChangeResource;
use App\Filament\Resources\CatalogSourceItems\CatalogSourceItemResource;
use App\Filament\Resources\CatalogSources\CatalogSourceResource;
use App\Filament\Resources\CatalogSources\SyncActions;
use App\Models\CatalogSource;
use App\Models\CatalogSourceItem;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Pantalla única de la sincronización (ADR-016): tarjetas con el conteo de cada
 * pendiente que filtran la tabla con un toque, sin abrir otras pantallas.
 */
class ListCatalogSourceItems extends ListRecords
{
    protected static string $resource = CatalogSourceItemResource::class;

    protected static ?string $title = 'Sincronización de catálogos';

    /**
     * Pestañas en orden de prioridad: se abre la primera que tenga algo pendiente.
     *
     * @var array<string, array{label: string, hint: string, tone: string, icon: string}>
     */
    public const CARDS = [
        'without_category' => ['label' => 'Sin categoría', 'hint' => 'Elige la categoría en la fila y se importa', 'tone' => 'warning', 'icon' => 'heroicon-o-tag'],
        'cost_up' => ['label' => 'Subió el costo', 'hint' => 'Revisa el precio sugerido', 'tone' => 'danger', 'icon' => 'heroicon-o-arrow-trending-up'],
        'cost_down' => ['label' => 'Bajó el costo', 'hint' => 'Puedes ganar más o bajar precio', 'tone' => 'success', 'icon' => 'heroicon-o-arrow-trending-down'],
        'new' => ['label' => 'Nuevos', 'hint' => 'Llegaron en la sincronización', 'tone' => 'info', 'icon' => 'heroicon-o-sparkles'],
        'out_of_stock' => ['label' => 'Agotados', 'hint' => 'Ya no los publica el proveedor', 'tone' => 'gray', 'icon' => 'heroicon-o-no-symbol'],
        'all' => ['label' => 'Todos', 'hint' => 'Todo el catálogo del proveedor', 'tone' => 'primary', 'icon' => 'heroicon-o-rectangle-stack'],
    ];

    public function getSubheading(): ?string
    {
        $source = CatalogSource::query()->whereNotNull('last_synced_at')->latest('last_synced_at')->first();

        return $source?->last_synced_at !== null
            ? 'Última sincronización: '.$source->last_synced_at->diffForHumans().'. Toca una tarjeta para ver solo eso.'
            : 'Toca una tarjeta para ver solo eso.';
    }

    protected function getHeaderActions(): array
    {
        return [
            SyncActions::syncFromModule(),
            ActionGroup::make([
                Action::make('exportAll')->label('Exportar lo que estás viendo')->icon(Heroicon::OutlinedArrowDownTray)
                    ->action(fn () => CatalogSourceItemResource::export(($this->getFilteredTableQuery()?->with(['offer.variant.product.category', 'catalogChanges', 'mapping'])->limit(10000)->get() ?? new Collection)->whereInstanceOf(CatalogSourceItem::class))),
                Action::make('sources')->label('Catálogos conectados')->icon(Heroicon::OutlinedCog6Tooth)
                    ->url(CatalogSourceResource::getUrl())->visible(fn () => CatalogSourceResource::canViewAny()),
                Action::make('history')->label('Historial de novedades')->icon(Heroicon::OutlinedClock)
                    ->url(CatalogChangeResource::getUrl())->visible(fn () => CatalogChangeResource::canViewAny()),
            ])->label('Más')->icon(Heroicon::OutlinedEllipsisVertical)->button()->color('gray'),
        ];
    }

    public function getTabs(): array
    {
        $tabs = [];

        foreach (array_keys(self::CARDS) as $key) {
            $tabs[$key] = Tab::make(self::CARDS[$key]['label'])->modifyQueryUsing(fn (Builder $query) => self::scope($query, $key));
        }

        return $tabs;
    }

    public function getDefaultActiveTab(): string|int|null
    {
        foreach ($this->counts() as $key => $count) {
            if ($key !== 'all' && $count > 0) {
                return $key;
            }
        }

        return 'all';
    }

    /**
     * Conteo de cada tarjeta (se ve de entrada, también en el celular).
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        return collect(array_keys(self::CARDS))
            ->mapWithKeys(fn (string $key) => [$key => self::scope(CatalogSourceItem::query(), $key)->count()])
            ->all();
    }

    /** Las tarjetas reemplazan la barra de pestañas (que en el celular se vuelve una lista sin conteos). */
    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.catalog-hub-cards')->viewData(['counts' => $this->counts(), 'active' => (string) $this->activeTab]),
            EmbeddedTable::make(),
        ]);
    }

    /**
     * @param  Builder<CatalogSourceItem>  $query
     * @return Builder<CatalogSourceItem>
     */
    private static function scope(Builder $query, string $key): Builder
    {
        return match ($key) {
            'without_category' => $query->withoutCategory()->where('is_visible', true),
            'cost_up' => $query->withPendingChange([CatalogChangeType::CostUp]),
            'cost_down' => $query->withPendingChange([CatalogChangeType::CostDown]),
            'new' => $query->withPendingChange([CatalogChangeType::Created, CatalogChangeType::Discovered, CatalogChangeType::BackInStock]),
            'out_of_stock' => $query->where('is_visible', false),
            default => $query,
        };
    }
}
