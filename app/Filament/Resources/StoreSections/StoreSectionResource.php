<?php

namespace App\Filament\Resources\StoreSections;

use App\Enums\StoreSectionType;
use App\Filament\Resources\StoreSections\Pages\ManageStoreSections;
use App\Models\Category;
use App\Models\Product;
use App\Models\StoreSection;
use App\Support\MediaStorage;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Inicio de la tienda (ADR-015): portada, banners de promoción, novedades, tendencia,
 * promociones, categorías y selecciones a mano, con orden y fechas de vigencia.
 */
class StoreSectionResource extends Resource
{
    protected static ?string $model = StoreSection::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static string|UnitEnum|null $navigationGroup = 'Catálogo';

    protected static ?string $navigationLabel = 'Diseño de la tienda';

    protected static ?string $modelLabel = 'sección';

    protected static ?string $pluralModelLabel = 'secciones del inicio';

    protected static ?string $slug = 'inicio-tienda';

    public static function form(Schema $schema): Schema
    {
        $type = fn (Get $get): ?StoreSectionType => $get('type') instanceof StoreSectionType ? $get('type') : StoreSectionType::tryFrom((string) $get('type'));

        return $schema
            ->columns(2)
            ->components([
                Select::make('type')->label('Tipo de sección')->options(StoreSectionType::class)->required()->native(false)->live()
                    ->helperText(fn (Get $get) => $type($get)?->getDescription())
                    ->columnSpanFull(),

                Section::make('Textos')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('eyebrow')->label('Rótulo pequeño')->maxLength(60)
                            ->placeholder(fn (Get $get) => $type($get)?->defaultEyebrow() ?? 'Ej. Solo este fin de semana'),
                        TextInput::make('title')->label('Título')->maxLength(120)
                            ->placeholder(fn (Get $get) => $type($get)?->defaultTitle() ?? 'Ej. Envío gratis en Cali')
                            ->required(fn (Get $get) => in_array($type($get), [StoreSectionType::Banner, StoreSectionType::Manual], true)),
                        TextInput::make('subtitle')->label('Texto')->maxLength(300)->columnSpanFull(),
                        TextInput::make('button_label')->label('Texto del botón')->maxLength(40)->placeholder('Ver más'),
                        TextInput::make('button_url')->label('Enlace del botón')->maxLength(255)
                            ->placeholder(url('/tienda'))
                            ->rule('regex:/^(https:\/\/|\/)/')
                            ->validationMessages(['regex' => 'Usa un enlace que empiece por https:// o por /'])
                            ->helperText('Ej. una categoría o la búsqueda de una promoción.'),
                    ])
                    ->hidden(fn (Get $get) => $type($get) === StoreSectionType::Benefits),

                FileUpload::make('image_path')->label('Imagen')->image()->imageEditor()
                    ->disk(StoreSection::IMAGE_DISK)->visibility(MediaStorage::uploadVisibility())->directory('store-sections')->maxSize(4096)
                    ->helperText('Horizontal, mínimo 1600 px de ancho. Máx. 4 MB.')
                    ->hintIcon(Heroicon::OutlinedInformationCircle, tooltip: 'En la portada, sin imagen se muestra un mosaico con tus productos.')
                    ->visible(fn (Get $get) => $type($get)?->hasImage() ?? false)
                    ->columnSpanFull(),

                Select::make('category_id')->label('Categoría')->native(false)->searchable()
                    ->options(fn () => Category::query()->active()->orderBy('name')->pluck('name', 'id'))
                    ->required(fn (Get $get) => $type($get) === StoreSectionType::Category)
                    ->visible(fn (Get $get) => $type($get) === StoreSectionType::Category),

                Select::make('product_ids')->label('Productos (en este orden)')->multiple()->searchable()->native(false)
                    ->getSearchResultsUsing(fn (string $search) => Product::query()->visibleInStore()
                        ->where(fn ($query) => $query->where('name', 'ilike', "%{$search}%")->orWhere('code', 'ilike', "%{$search}%"))
                        ->limit(30)->pluck('name', 'id'))
                    ->getOptionLabelsUsing(fn (array $values) => Product::query()->whereIn('id', $values)->pluck('name', 'id'))
                    ->required(fn (Get $get) => $type($get) === StoreSectionType::Manual)
                    ->visible(fn (Get $get) => $type($get) === StoreSectionType::Manual)
                    ->columnSpanFull(),

                TextInput::make('item_limit')->label('Cuántos mostrar')->numeric()->minValue(1)->maxValue(24)->default(8)->required()
                    ->visible(fn (Get $get) => ($type($get)?->showsProducts() ?? false) || $type($get) === StoreSectionType::Categories),

                Section::make('Publicación')
                    ->columns(['default' => 1, 'sm' => 3])
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('is_active')->label('Visible en la tienda')->default(true)->inline(false),
                        DateTimePicker::make('starts_at')->label('Desde')->seconds(false)->timezone('America/Bogota')
                            ->helperText('Vacío = desde ya.'),
                        DateTimePicker::make('ends_at')->label('Hasta')->seconds(false)->timezone('America/Bogota')->after('starts_at')
                            ->helperText('Vacío = sin fecha de fin. Útil para promociones.'),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->emptyStateHeading('El inicio usa la versión sugerida')
            ->emptyStateDescription('Carga el inicio sugerido para editarlo, o crea tus propias secciones.')
            ->columns([
                TextColumn::make('type')->label('Sección')->badge()->color('gray'),
                TextColumn::make('title')->label('Título')->weight('medium')
                    ->state(fn (StoreSection $record) => $record->displayTitle() ?? $record->category?->name)->placeholder('—')
                    ->description(fn (StoreSection $record) => $record->displayEyebrow()),
                TextColumn::make('validity')->label('Vigencia')
                    ->state(fn (StoreSection $record) => match (true) {
                        $record->ends_at !== null && $record->ends_at->isPast() => 'Terminó',
                        $record->starts_at !== null && $record->starts_at->isFuture() => 'Desde '.$record->starts_at->timezone('America/Bogota')->format('d/m g:i a'),
                        $record->ends_at !== null => 'Hasta '.$record->ends_at->timezone('America/Bogota')->format('d/m g:i a'),
                        default => 'Siempre',
                    })
                    ->badge()
                    ->color(fn (StoreSection $record) => $record->ends_at?->isPast() ? 'danger' : 'gray'),
                ToggleColumn::make('is_active')->label('Visible'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageStoreSections::route('/'),
        ];
    }
}
