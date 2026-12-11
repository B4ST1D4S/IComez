<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Domain\Catalog\ProductReference;
use App\Models\Brand;
use App\Support\CurrentOrganization;
use App\Support\MediaStorage;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;

/**
 * Edición completa del producto maestro. El estado se cambia con las acciones del
 * encabezado (no desde el formulario) para respetar la máquina de estados.
 */
class ProductForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Información')
                    ->columns(2)
                    ->columnSpan(2)
                    ->schema([
                        TextInput::make('name')->label('Nombre')->required()->maxLength(255)->columnSpanFull(),
                        TextInput::make('reference')->label('Referencia o modelo')->maxLength(ProductReference::MAX_LENGTH)->placeholder('602-A')
                            ->helperText('Se toma sola del final del nombre al importar; corrígela si hace falta.'),
                        TextInput::make('slug')->label('URL')->prefix('/producto/')->required()->alphaDash()->maxLength(255)
                            ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('organization_id', app(CurrentOrganization::class)->id()))
                            ->columnSpanFull(),
                        Select::make('category_id')->label('Categoría')->relationship('category', 'name')->searchable()->preload()->required(),
                        self::brandSelect(),
                        Textarea::make('short_description')->label('Descripción corta')->rows(2)->maxLength(500)->columnSpanFull(),
                        RichEditor::make('description')->label('Descripción')
                            ->toolbarButtons([['bold', 'italic', 'underline'], ['h2', 'h3'], ['bulletList', 'orderedList'], ['undo', 'redo']])
                            ->columnSpanFull(),
                    ]),

                Section::make('Visibilidad')
                    ->columnSpan(1)
                    ->schema([
                        Toggle::make('is_featured')->label('Destacado en la tienda'),
                    ]),

                PricingSection::make(),

                Section::make('Fotos')
                    ->description('Arrastra para ordenar. La primera es la principal.')
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('images')
                            ->hiddenLabel()
                            ->relationship()
                            ->orderColumn('sort_order')
                            ->reorderable()
                            ->grid(4)
                            ->defaultItems(0)
                            ->addActionLabel('Agregar foto')
                            ->schema([
                                FileUpload::make('path')->hiddenLabel()->image()->imageEditor()->required()
                                    ->disk(MediaStorage::DISK)->visibility(MediaStorage::uploadVisibility())->directory('products')->maxSize(4096),
                                TextInput::make('alt')->label('Texto alternativo')->maxLength(255),
                            ]),
                    ]),

                Section::make('Video corto')
                    ->description('Opcional. Se reproduce solo y en silencio en «Vitrina Social», «Descubre» y la ficha; la portada es la primera foto. Recomendado: vertical, de 5 a 30 segundos, MP4.')
                    ->columnSpanFull()
                    ->collapsible()
                    ->schema([
                        FileUpload::make('video_path')->hiddenLabel()
                            ->acceptedFileTypes(['video/mp4', 'video/webm', 'video/quicktime'])
                            ->disk(MediaStorage::DISK)->visibility(MediaStorage::uploadVisibility())->directory('products/videos')->maxSize(25600)
                            ->helperText('Máximo 25 MB. Formatos: MP4, WebM o MOV (iPhone).'),
                    ]),

                Section::make('Ficha técnica')
                    ->columnSpanFull()
                    ->collapsed()
                    ->schema([
                        Repeater::make('specifications')
                            ->hiddenLabel()
                            ->columns(2)
                            ->defaultItems(0)
                            ->addActionLabel('Agregar característica')
                            ->schema([
                                TextInput::make('label')->label('Característica')->required()->placeholder('Batería'),
                                TextInput::make('value')->label('Valor')->required()->placeholder('20 horas'),
                            ]),
                    ]),

                Section::make('SEO')
                    ->columns(2)
                    ->columnSpanFull()
                    ->collapsed()
                    ->schema([
                        TextInput::make('seo_title')->label('Título SEO')->maxLength(70),
                        TextInput::make('seo_description')->label('Descripción SEO')->maxLength(160),
                    ]),
            ]);
    }

    public static function brandSelect(): Select
    {
        return Select::make('brand_id')->label('Marca')
            ->relationship('brand', 'name')
            ->searchable()->preload()
            ->createOptionForm([TextInput::make('name')->label('Marca')->required()->maxLength(255)])
            ->createOptionUsing(fn (array $data): int => Brand::query()->firstOrCreate(
                ['slug' => Str::slug($data['name'])],
                ['name' => $data['name']],
            )->id);
    }
}
