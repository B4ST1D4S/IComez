<?php

namespace App\Filament\Resources\CatalogSources\RelationManagers;

use App\Filament\Resources\CatalogSources\SyncActions;
use App\Models\CatalogSource;
use App\Models\Category;
use Filament\Actions\BulkAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\SelectColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

/**
 * Categorías del proveedor: aquí se elige cuáles importar y a qué categoría de IComez van.
 * Aparecen después de la primera sincronización.
 */
class CategoryMappingsRelationManager extends RelationManager
{
    protected static string $relationship = 'categoryMappings';

    protected static ?string $title = 'Categorías del proveedor';

    public function table(Table $table): Table
    {
        return $table
            ->description('Activa «Importar» en las categorías que quieres vender. Los productos llegan como «Importado» para que los revises y publiques.')
            ->emptyStateHeading('Aún no hay categorías')
            ->emptyStateDescription('Sincroniza una vez y aquí aparecerán las categorías del catálogo del proveedor.')
            ->paginated(false)
            ->columns([
                TextColumn::make('external_name')->label('Categoría del proveedor')->weight('medium'),
                TextColumn::make('products_seen')->label('Productos')->numeric()->alignEnd(),
                SelectColumn::make('category_id')->label('Va a la categoría de IComez')
                    ->options(fn () => Category::query()->active()->orderBy('sort_order')->pluck('name', 'id')->all())
                    ->placeholder('Sin categoría'),
                ToggleColumn::make('import_enabled')->label('Importar'),
                ToggleColumn::make('auto_publish')->label('Publicar solo')
                    ->tooltip('Lo nuevo se publica solo con el precio sugerido cuando ya tiene foto y categoría (ADR-018).'),
            ])
            ->toolbarActions([
                BulkAction::make('enable')->label('Importar seleccionadas')
                    ->requiresConfirmation()
                    ->modalHeading('Importar las categorías seleccionadas')
                    ->modalDescription('Las marca para importar y sincroniza el catálogo ahora: sus productos llegan como «Importado» en un par de minutos. Los agotados en el proveedor no se traen.')
                    ->action(function (Collection $records): void {
                        $records->each->update(['import_enabled' => true]);

                        $source = $this->getOwnerRecord();

                        if ($source instanceof CatalogSource) {
                            SyncActions::queue($source);
                        }
                    })
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('disable')->label('No importar')->color('gray')
                    ->action(fn (Collection $records) => $records->each->update(['import_enabled' => false]))
                    ->deselectRecordsAfterCompletion(),
            ]);
    }
}
