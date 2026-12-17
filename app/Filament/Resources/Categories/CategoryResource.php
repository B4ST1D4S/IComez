<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Resources\Categories\Pages\ManageCategories;
use App\Filament\Support\Fields;
use App\Models\Category;
use App\Support\CurrentOrganization;
use App\Support\MediaStorage;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use UnitEnum;

class CategoryResource extends Resource
{
    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static string|UnitEnum|null $navigationGroup = 'Catálogo';

    protected static ?string $modelLabel = 'categoría';

    protected static ?string $pluralModelLabel = 'categorías';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $slug = 'categorias';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'sm' => 2])
            ->components([
                TextInput::make('name')->label('Nombre')->required()->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(function (Get $get, Set $set, ?string $state, string $operation): void {
                        if ($operation === 'create' || blank($get('slug'))) {
                            $set('slug', Str::slug((string) $state));
                        }
                    }),
                TextInput::make('slug')->label('URL')->prefix('/categoria/')->required()->maxLength(255)->alphaDash()
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('organization_id', app(CurrentOrganization::class)->id())),
                Select::make('parent_id')->label('Categoría padre')
                    ->relationship('parent', 'name', fn (Builder $query, ?Category $record) => $query->when($record, fn ($q) => $q->whereKeyNot($record->id)))
                    ->searchable()->preload()->placeholder('Ninguna (categoría principal)'),
                Toggle::make('is_active')->label('Activa')->default(true)->inline(false),

                Section::make('Precios por defecto')
                    ->description('Los productos de esta categoría y sus subcategorías los usan si no tienen uno propio.')
                    ->columns(['default' => 1, 'sm' => 2])
                    ->columnSpanFull()
                    ->schema([
                        Fields::percent('margin_percent', 'Margen sobre precio de venta')
                            ->helperText('Sin valor = los productos deben tener margen propio para publicarse.'),
                        Fields::taxRate('tax_rate', 'IVA de venta'),
                    ]),

                Section::make('Presentación y SEO')
                    ->columns(['default' => 1, 'sm' => 2])
                    ->columnSpanFull()
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        // Imagen a un lado y textos al otro: sin una franja vacía al lado de la imagen.
                        FileUpload::make('image_path')->label('Imagen')->image()->disk(MediaStorage::DISK)->visibility(MediaStorage::uploadVisibility())->directory('categories')
                            ->imageEditor()->maxSize(2048),
                        Group::make([
                            Textarea::make('description')->label('Descripción')->rows(2),
                            TextInput::make('seo_title')->label('Título SEO')->maxLength(70),
                            TextInput::make('seo_description')->label('Descripción SEO')->maxLength(160),
                        ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('parent')->withCount('products'))
            ->reorderable('sort_order')
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')->label('Categoría')->searchable()->weight('medium')
                    ->description(fn (Category $record) => $record->parent ? 'en '.$record->parent->name : null),
                TextColumn::make('margin_percent')->label('Margen')->suffix(' %')->placeholder('—')
                    ->formatStateUsing(fn ($state) => rtrim(rtrim((string) $state, '0'), '.')),
                TextColumn::make('tax_rate')->label('IVA')->suffix(' %')->placeholder('—')
                    ->formatStateUsing(fn ($state) => rtrim(rtrim((string) $state, '0'), '.')),
                TextColumn::make('products_count')->label('Productos')->numeric()->alignEnd(),
                IconColumn::make('is_active')->label('Activa')->boolean(),
            ])
            ->filters([
                SelectFilter::make('parent_id')->label('Categoría padre')->relationship('parent', 'name'),
                TernaryFilter::make('is_active')->label('Activa'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCategories::route('/'),
        ];
    }
}
