<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Domain\Catalog\Actions\ToggleProductSoldOut;
use App\Domain\Catalog\ProductReference;
use App\Enums\ProductStatus;
use App\Filament\Support\Fields;
use App\Models\Brand;
use App\Models\Product;
use App\Support\CurrentOrganization;
use App\Support\MediaStorage;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;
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
            ->columns(['default' => 1, 'lg' => 3])
            ->components([
                // Columna principal: lo que se escribe.
                Section::make('Información')
                    ->columns(['default' => 1, 'sm' => 2])
                    ->columnSpan(['default' => 1, 'lg' => 2])
                    ->schema([
                        TextInput::make('name')->label('Nombre')->required()->maxLength(255)->columnSpanFull(),
                        Select::make('category_id')->label('Categoría')->relationship('category', 'name')->searchable()->preload()->required(),
                        self::brandSelect(),
                        TextInput::make('reference')->label('Referencia o modelo')->maxLength(ProductReference::MAX_LENGTH)->placeholder('602-A')
                            ->helperText('Se toma del final del nombre al importar.'),
                        TextInput::make('slug')->label('URL')->prefix('/producto/')->required()->alphaDash()->maxLength(255)
                            ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('organization_id', app(CurrentOrganization::class)->id())),
                        Textarea::make('short_description')->label('Descripción corta')->rows(2)->autosize()->maxLength(500)->columnSpanFull()
                            ->placeholder('Una o dos frases: lo que lo hace especial.'),
                        RichEditor::make('description')->label('Descripción')
                            ->toolbarButtons([['bold', 'italic', 'underline'], ['h2', 'h3'], ['bulletList', 'orderedList'], ['undo', 'redo']])
                            ->extraInputAttributes(['style' => 'min-height: 9rem'])
                            ->columnSpanFull(),
                    ]),

                // Columna lateral: resumen, fotos y video, sin huecos al lado de «Información».
                Group::make([
                    Section::make('Resumen')
                        ->compact()
                        ->schema([
                            Html::make(fn (?Product $record) => self::summary($record)),
                            Toggle::make('is_featured')->label('Destacado en la tienda')->inline(),
                        ]),

                    Section::make('Fotos')
                        ->description('Suelta varias a la vez. Arrastra para ordenar: la primera es la principal.')
                        ->compact()
                        ->schema([
                            FileUpload::make('photo_paths')->hiddenLabel()->multiple()->reorderable()->appendFiles()->image()->imageEditor()
                                ->disk(MediaStorage::DISK)->visibility(MediaStorage::uploadVisibility())->directory('products')->maxFiles(20)->maxSize(4096)
                                ->panelLayout('grid')->imagePreviewHeight('130')
                                // Sin consultar el almacenamiento foto por foto: abre más rápido y nunca quita
                                // de la lista una foto porque la consulta a R2 falló un instante.
                                ->fetchFileInformation(false)
                                ->helperText('Máx. 4 MB por foto.'),
                        ]),

                    Section::make('Video corto')
                        ->description('Opcional. Vertical, de 5 a 30 s; se reproduce en silencio en la ficha, «Vitrina Social» y «Descubre».')
                        ->compact()
                        ->collapsible()
                        ->collapsed(fn (?Product $record) => blank($record?->video_path))
                        ->schema([
                            FileUpload::make('video_path')->hiddenLabel()
                                ->acceptedFileTypes(['video/mp4', 'video/webm', 'video/quicktime'])
                                ->disk(MediaStorage::DISK)->visibility(MediaStorage::uploadVisibility())->directory('products/videos')->maxSize(25600)
                                ->helperText('Máximo 25 MB. MP4, WebM o MOV (iPhone).'),
                        ]),
                ])->columnSpan(['default' => 1, 'lg' => 1]),

                PricingSection::make(),

                // Lo que se usa poco, cerrado y lado a lado (en celular uno debajo del otro).
                Section::make('Ficha técnica')
                    ->description('Características: batería, medidas, material…')
                    ->columnSpan(['default' => 1, 'lg' => 2])
                    ->compact()
                    ->collapsible()
                    ->collapsed(fn (?Product $record) => blank($record?->specifications))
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
                    ->description('Cómo sale en Google.')
                    ->columnSpan(['default' => 1, 'lg' => 1])
                    ->compact()
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        TextInput::make('seo_title')->label('Título SEO')->maxLength(70),
                        Textarea::make('seo_description')->label('Descripción SEO')->rows(2)->autosize()->maxLength(160),
                    ]),
            ]);
    }

    /** Resumen del producto: código, estado, precio, variantes y enlace a la tienda. */
    private static function summary(?Product $record): HtmlString
    {
        if ($record === null) {
            return new HtmlString('');
        }

        $price = $record->storePrice() ?? $record->variants()->where('is_active', true)->min('price');
        $variants = $record->variants()->where('is_active', true)->count();
        $soldOut = app(ToggleProductSoldOut::class)->isSoldOut($record->loadMissing('variants.offers.supplier'));
        $statusLabel = $soldOut ? ProductStatus::OutOfStock->getLabel() : $record->status->getLabel();
        $color = $soldOut ? '#e11d48' : match ($record->status) {
            ProductStatus::Published => '#16a34a',
            ProductStatus::Archived, ProductStatus::Rejected => '#6b7280',
            ProductStatus::OutOfStock, ProductStatus::Paused => '#d97706',
            default => '#6366f1',
        };
        $row = fn (string $label, string $value): string => '<div style="display:flex;justify-content:space-between;gap:8px;padding:5px 0;border-top:1px solid rgb(127 127 127 / .15)"><span style="opacity:.65">'.$label.'</span><span style="font-weight:600;text-align:right">'.$value.'</span></div>';

        $html = '<div style="font-size:13px">'
            .'<div style="display:flex;align-items:center;justify-content:space-between;gap:8px;padding-bottom:8px">'
            .'<span style="font-family:ui-monospace,monospace;opacity:.75">'.e((string) $record->code).'</span>'
            .'<span style="background:'.$color.'1f;color:'.$color.';border-radius:999px;padding:2px 10px;font-weight:700;font-size:12px">'.e($statusLabel).'</span></div>'
            .$row('Precio en la tienda', $price !== null ? e(Fields::cop((int) $price)) : '<span style="color:#d97706">Sin precio</span>')
            .$row('Variantes', (string) $variants)
            .$row('Fotos', (string) $record->images()->count());

        // Proveedor y lo que reporta (D-58): solo quien puede ver datos de proveedores.
        if (auth()->user()?->can('offers.view_costs') ?? false) {
            $offers = $record->variants->where('is_active', true)->flatMap(fn ($variant) => $variant->offers)->where('is_active', true)->unique('id');

            foreach ($offers as $offer) {
                $availability = $offer->availability_status;
                $tone = $availability->allowsSelling() ? '#16a34a' : '#e11d48';
                $html .= $row(
                    'Proveedor',
                    e($offer->supplier->name).'<br><span style="font-size:12px;font-weight:600;color:'.$tone.'">'.e($availability->getLabel()).'</span>',
                );
            }

            if ($offers->isEmpty()) {
                $html .= $row('Proveedor', '<span style="opacity:.6">Sin proveedor</span>');
            }
        }

        if ($soldOut && $record->status === ProductStatus::Published) {
            $html .= '<p style="margin-top:8px;padding:6px 10px;border-radius:8px;background:#fff1f2;color:#be123c;font-size:12px">En la tienda se ve «Agotado» porque el proveedor no lo tiene. Usa «Quitar agotado» si sabes que sí hay.</p>';
        }

        if ($record->status === ProductStatus::Published) {
            $html .= '<a href="'.e($record->storeUrl()).'" target="_blank" rel="noopener" style="display:inline-flex;align-items:center;gap:6px;margin-top:8px;font-weight:600;color:var(--primary-600)">Ver en la tienda ↗</a>';
        }

        return new HtmlString($html.'</div>');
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
