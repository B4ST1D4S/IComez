<?php

namespace App\Filament\Resources\CatalogSources;

use App\Domain\CatalogSync\CatalogSyncException;
use App\Domain\CatalogSync\ReferencePriceProfit;
use App\Domain\CatalogSync\SyncCatalogSource;
use App\Domain\CatalogSync\SyncProgress;
use App\Domain\CatalogSync\SyncResult;
use App\Filament\Resources\CatalogSourceItems\CatalogSourceItemResource;
use App\Jobs\SyncCatalogSourceJob;
use App\Models\CatalogSource;
use App\Models\User;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;

/**
 * Botones de sincronización. La lógica vive en App\Domain\CatalogSync\SyncCatalogSource.
 */
final class SyncActions
{
    public static function syncNow(): Action
    {
        return Action::make('syncNow')
            ->label('Sincronizar ahora')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('primary')
            ->requiresConfirmation()
            ->modalDescription('Lee el catálogo en línea del proveedor: crea los productos nuevos de las categorías elegidas y actualiza costos y disponibilidad.')
            ->action(fn (CatalogSource $record, Action $action) => self::start($action, $record));
    }

    /**
     * «Sincronizar ahora» en la pantalla del módulo: con un solo catálogo no pregunta nada;
     * con varios, se elige cuál (o todos).
     */
    public static function syncFromModule(): Action
    {
        $sources = fn () => CatalogSource::query()->with('supplier')->where('is_active', true)->get();

        return Action::make('syncFromModule')
            ->label('Sincronizar ahora')
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('primary')
            ->visible(fn () => (auth()->user()?->can('catalog_sync.manage') ?? false) && $sources()->isNotEmpty())
            ->requiresConfirmation()
            ->modalHeading('Sincronizar catálogo')
            ->modalDescription('Lee el catálogo del proveedor: importa lo nuevo de las categorías enlazadas y actualiza costos y disponibilidad.')
            ->schema(fn () => $sources()->count() > 1 ? [
                Select::make('source_id')->label('Catálogo')->placeholder('Todos')
                    ->options($sources()->mapWithKeys(fn (CatalogSource $source) => [$source->id => $source->supplier->name])),
            ] : [])
            ->action(function (array $data, Action $action) use ($sources): void {
                $selected = $sources()->when(filled($data['source_id'] ?? null), fn ($list) => $list->where('id', (int) $data['source_id']));

                foreach ($selected as $source) {
                    self::start($action, $source);
                }
            });
    }

    /**
     * Pone en todos los productos del catálogo la ganancia (Detal − Mayorista) y la mensajería
     * configuradas (opción «Calcular el precio con el precio detal del proveedor»).
     */
    public static function applyReferencePricing(): Action
    {
        return Action::make('applyReferencePricing')
            ->label('Aplicar a los productos del catálogo')
            ->icon(Heroicon::OutlinedCalculator)
            ->color('gray')
            ->visible(fn (CatalogSource $record) => $record->use_reference_price && (auth()->user()?->can('prices.update') ?? false))
            ->requiresConfirmation()
            ->modalHeading('Calcular precios con el detal del proveedor')
            ->modalDescription(fn (CatalogSource $record) => 'A cada producto de '.$record->supplier->name.' se le pone ganancia = (Detal − Mayorista)'
                .($record->shipping_per_unit ? ' y mensajería de $'.number_format($record->shipping_per_unit, 0, ',', '.') : '')
                .'. Su precio sugerido queda en Detal + mensajería + IVA si aplica. Reemplaza la ganancia y la mensajería que tengan.')
            ->action(function (CatalogSource $record): void {
                abort_unless(auth()->user()?->can('prices.update') ?? false, 403);

                $changed = app(ReferencePriceProfit::class)->applyToSource($record);

                Notification::make()->success()->title("{$changed} productos ajustados")
                    ->body('Ya tienen ganancia y precio sugerido. Publícalos con su precio sugerido desde Productos.')->send();
            });
    }

    public static function importFile(): Action
    {
        return Action::make('importFile')
            ->label('Importar archivo')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->color('gray')
            ->modalDescription('Sube la lista de productos copiada del catálogo (archivo .json). Útil si la lectura automática falla.')
            ->schema([
                FileUpload::make('file')->label('Archivo JSON')->required()->disk('local')->directory('catalog-imports')
                    ->acceptedFileTypes(['application/json', 'text/plain', 'text/json'])->maxSize(10240),
                Toggle::make('is_complete')->label('Es el catálogo completo')->default(false)
                    ->helperText('Si lo activas, lo que no esté en el archivo se marca agotado.'),
            ])
            ->action(function (CatalogSource $record, array $data, Action $action): void {
                $path = (string) $data['file'];
                $json = (string) Storage::disk('local')->get($path);
                Storage::disk('local')->delete($path);

                self::run($action, fn () => app(SyncCatalogSource::class)->fromJson($record, $json, self::user(), (bool) $data['is_complete']));
            });
    }

    /**
     * Deja la sincronización corriendo en segundo plano y avisa: el resultado aparece en la
     * lista al terminar. Ningún proveedor se sincroniza dentro de la página: Treinta lee página
     * por página y un catálogo nuevo de vercatalogo puede crear cientos de productos, y el
     * servidor corta las peticiones largas («Error al cargar la página»).
     */
    private static function start(Action $action, CatalogSource $source): void
    {
        self::queue($source);
    }

    /** Encola la sincronización del catálogo y avisa (también lo usan las categorías del proveedor). */
    public static function queue(CatalogSource $source): void
    {
        // Bloquea un segundo intento solo si la actual avanzó hace poco (si se cortó, se puede reintentar).
        $current = SyncProgress::get($source->id);

        if ($current !== null && $current['phase'] !== SyncProgress::QUEUED && now()->getTimestamp() - $current['updated_at'] < 300) {
            Notification::make()->warning()->title('Ya hay una sincronización de '.$source->supplier->name.' en curso')->body('Su avance se ve en «Catálogos conectados».')->send();

            return;
        }

        SyncProgress::put($source->id, ['phase' => SyncProgress::QUEUED]);
        SyncCatalogSourceJob::dispatch($source->id, self::user()->id);

        Notification::make()->info()
            ->title('Sincronización de '.$source->supplier->name.' en curso')
            ->body(($source->provider === CatalogSource::PROVIDER_TREINTA ? 'El catálogo de Treinta se lee página por página y tarda unos minutos. ' : 'Puede tardar un par de minutos si hay muchos productos nuevos. ').'Puedes seguir trabajando: al terminar, las novedades aparecen aquí y el resultado en «Catálogos conectados».')
            ->persistent()
            ->send();
    }

    /** @param Closure(): SyncResult $callback */
    private static function run(Action $action, Closure $callback): void
    {
        try {
            $result = $callback();
        } catch (CatalogSyncException $exception) {
            Notification::make()->danger()->title('No se pudo sincronizar')->body($exception->getMessage())->persistent()->send();
            $action->halt();

            return;
        }

        $notification = Notification::make()
            ->status($result->status() === 'ok' ? 'success' : 'warning')
            ->title('Sincronización terminada')
            ->body($result->summary().($result->skippedCategories > 0 ? '. Lo que no se importó aparece en «Sin categoría»: elígela en la fila y se importa solo.' : ''))
            ->persistent();

        if ($result->runId !== null && $result->noveltyCount() > 0) {
            $notification->actions([
                Action::make('viewChanges')->label("Ver {$result->noveltyCount()} novedades")->button()
                    ->url(CatalogSourceItemResource::getUrl()),
            ]);
        }

        $notification->send();
    }

    private static function user(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
