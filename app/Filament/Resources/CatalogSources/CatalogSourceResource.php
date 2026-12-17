<?php

namespace App\Filament\Resources\CatalogSources;

use App\Domain\CatalogSync\SyncProgress;
use App\Filament\Resources\CatalogSources\Pages\CreateCatalogSource;
use App\Filament\Resources\CatalogSources\Pages\EditCatalogSource;
use App\Filament\Resources\CatalogSources\Pages\ListCatalogSources;
use App\Filament\Resources\CatalogSources\RelationManagers\CategoryMappingsRelationManager;
use App\Filament\Support\Fields;
use App\Models\CatalogSource;
use App\Models\Supplier;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Catálogos en línea de proveedores que IComez sincroniza (ADR-010).
 */
class CatalogSourceResource extends Resource
{
    protected static ?string $model = CatalogSource::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static string|UnitEnum|null $navigationGroup = 'Abastecimiento';

    protected static ?string $modelLabel = 'catálogo de proveedor';

    protected static ?string $pluralModelLabel = 'catálogos de proveedores';

    protected static ?string $navigationLabel = 'Catálogos conectados';

    /** Se configura desde «Sincronización de catálogos» (botón «Catálogos conectados»). */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'catalogos-proveedores';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Catálogo')
                ->description('Solo se sincroniza si el proveedor tiene registrada en su ficha la fecha en que autorizó leer su catálogo.')
                ->columns(['default' => 1, 'sm' => 2, 'xl' => 3])
                ->columnSpanFull()
                ->schema([
                    Select::make('supplier_id')->label('Proveedor')->relationship('supplier', 'name')->searchable()->preload()->required()
                        ->helperText(fn (?string $state) => $state && Supplier::query()->find($state)?->catalog_access_authorized_at === null
                            ? '⚠ Este proveedor aún no tiene autorización registrada.' : null)
                        ->live(),
                    // Cada plataforma tiene su propio lector; lo de después (categorías, novedades, fotos) es común.
                    Select::make('provider')->label('Plataforma del catálogo')->options(CatalogSource::PROVIDERS)->required()->native(false)
                        ->default(CatalogSource::PROVIDER_VERCATALOGO)->live()
                        ->helperText(fn (?string $state) => $state === CatalogSource::PROVIDER_TREINTA
                            ? 'Treinta: el precio «Mayorista» es tu costo (nunca lo ve el cliente) y el «Detal» queda como referencia interna. Se lee el stock del proveedor. La lectura tarda unos minutos y corre en segundo plano.'
                            : null),
                    TextInput::make('url')->label('Enlace del catálogo')->required()->url()->maxLength(255)
                        ->placeholder(fn (Get $get) => $get('provider') === CatalogSource::PROVIDER_TREINTA ? 'https://catalogo.treinta.co/nombre-tienda' : 'https://vercatalogo.com/…')
                        ->startsWith(fn (Get $get) => $get('provider') === CatalogSource::PROVIDER_TREINTA ? ['https://catalogo.treinta.co/'] : ['https://vercatalogo.com/'])
                        ->validationMessages(['starts_with' => 'El enlace no corresponde a la plataforma elegida.']),
                    Toggle::make('use_reference_price')->label('Calcular el precio con el precio detal del proveedor')
                        ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'La ganancia de cada producto queda en (Detal − Mayorista). Precio sugerido = Detal + mensajería + IVA si aplica (Configuración comercial).')
                        ->default(true)->inline(false)
                        ->visible(fn (Get $get) => $get('provider') === CatalogSource::PROVIDER_TREINTA),
                    Fields::money('shipping_per_unit', 'Mensajería a sumar por producto')
                        ->helperText('Se suma al precio de cada producto. Vacío = no se suma.')
                        ->visible(fn (Get $get) => $get('provider') === CatalogSource::PROVIDER_TREINTA),
                    Select::make('price_field')->label('¿Qué precio del catálogo es tu costo?')->options(CatalogSource::PRICE_FIELDS)->required()->native(false)->default('pcia')
                        ->visible(fn (Get $get) => $get('provider') !== CatalogSource::PROVIDER_TREINTA),
                    Toggle::make('import_without_cost')->label('Importar aunque no tenga precio')->default(false)->inline(false)
                        ->helperText('Para catálogos sin precios.')
                        ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'Los productos llegan con «Costo pendiente» y no se pueden publicar hasta que el proveedor registre su costo («Pedir costos al proveedor»).')
                        ->visible(fn (Get $get) => $get('provider') !== CatalogSource::PROVIDER_TREINTA),
                    Fields::taxRate('cost_tax_rate', 'IVA que te cobra el proveedor sobre ese precio')->required()->default('19.00')
                        ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'El precio del catálogo es sin IVA; aquí indicas cuánto IVA te factura.'),
                    Select::make('sync_interval_minutes')->label('Sincronizar cada')->required()->native(false)->default(120)
                        ->options([30 => '30 minutos', 60 => '1 hora', 120 => '2 horas', 240 => '4 horas', 720 => '12 horas', 1440 => '1 día']),
                    Toggle::make('is_active')->label('Sincronización automática activa')->default(true)->inline(false),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // Se refresca sola mientras haya una sincronización en curso (avance en vivo).
            ->poll(fn () => CatalogSource::query()->pluck('id')->contains(fn (int $id) => SyncProgress::get($id) !== null) ? '5s' : null)
            ->columns([
                TextColumn::make('supplier.name')->label('Proveedor')->weight('medium')->description(fn (CatalogSource $record) => $record->url),
                // Mientras sincroniza en segundo plano (Treinta) se ve «En curso» con su avance.
                TextColumn::make('last_status')->label('Última sincronización')->badge()
                    ->getStateUsing(fn (CatalogSource $record) => SyncProgress::get($record->id) !== null ? 'running' : $record->last_status)
                    ->formatStateUsing(fn (?string $state) => match ($state) {
                        'running' => 'En curso', 'ok' => 'Correcta', 'warning' => 'Con avisos', 'failed' => 'Falló', default => 'Nunca'
                    })
                    ->color(fn (?string $state) => match ($state) {
                        'running' => 'info', 'ok' => 'success', 'warning' => 'warning', 'failed' => 'danger', default => 'gray'
                    })
                    ->description(fn (CatalogSource $record) => $record->last_synced_at?->diffForHumans()),
                TextColumn::make('last_message')->label('Resultado')->wrap()->limit(140)->placeholder('—')
                    ->getStateUsing(fn (CatalogSource $record) => ($progress = SyncProgress::get($record->id)) !== null ? SyncProgress::label($progress) : $record->last_message)
                    ->color(fn (CatalogSource $record) => SyncProgress::get($record->id) !== null ? 'info' : null)
                    ->weight(fn (CatalogSource $record) => SyncProgress::get($record->id) !== null ? 'medium' : null),
                TextColumn::make('offers_count')->label('Productos vinculados')->counts('offers')->numeric()->alignEnd(),
            ])
            ->recordActions([
                SyncActions::syncNow(),
                SyncActions::applyReferencePricing(),
                EditAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            CategoryMappingsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCatalogSources::route('/'),
            'create' => CreateCatalogSource::route('/create'),
            'edit' => EditCatalogSource::route('/{record}/edit'),
        ];
    }
}
