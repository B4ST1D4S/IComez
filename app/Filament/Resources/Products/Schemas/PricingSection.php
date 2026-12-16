<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Domain\Pricing\PricingPreview;
use App\Filament\Support\Fields;
use App\Models\OfferCostChange;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SupplierOffer;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\HtmlString;

/**
 * Sección «Precio y rentabilidad» del producto (ADR-012): todo lo que forma el precio en un
 * solo lugar, editable, con el precio sugerido calculado en vivo. El precio publicado no
 * cambia solo: se aplica con el botón «Aplicar precio sugerido».
 */
final class PricingSection
{
    public static function make(): Section
    {
        $canSeeCosts = fn () => auth()->user()?->can('offers.view_costs') ?? false;
        $canEditCosts = fn () => auth()->user()?->can('offers.manage') ?? false;

        return Section::make('Precio y rentabilidad')
            ->description('Precio sugerido = costo + gastos + ganancia + IVA de venta (+ redondeo). Se aplica con el botón «Aplicar precio sugerido».')
            ->columnSpanFull()
            ->columns(2)
            ->visible($canSeeCosts)
            ->schema([
                // Arriba, a lo ancho: la compra. Abajo, lado a lado y de alto parejo: ganancia y cálculo.
                Fieldset::make('Compra al proveedor')
                    ->columnSpanFull()
                    ->columns(['default' => 1, 'sm' => 3])
                    ->visible(fn (?Product $record) => self::singleVariant($record)?->costOffer() !== null)
                    ->schema([
                        Fields::money('pricing.cost', 'Precio de compra (sin IVA)')->required()->minValue(1)->live(onBlur: true)
                            ->disabled(fn () => ! $canEditCosts())
                            ->helperText('La sincronización con el proveedor lo actualiza. Cada cambio queda en el historial.'),
                        Fields::taxRate('pricing.cost_tax_rate', 'IVA que te cobra')->required()->live()->disabled(fn () => ! $canEditCosts()),
                        Fields::money('pricing.inbound_cost', 'Transporte / recogida por unidad')->live(onBlur: true)->disabled(fn () => ! $canEditCosts()),
                    ]),
                Fieldset::make('Ganancia, gastos e IVA')
                    ->columns(['default' => 1, 'sm' => 2])
                    ->schema([
                        ToggleButtons::make('margin_mode')->label('Ganancia en')->inline()->live()->dehydrated()
                            ->options(['percent' => '% del precio de venta', 'amount' => 'Pesos fijos'])
                            ->columnSpanFull(),
                        Fields::percent('margin_percent', 'Margen % sobre el precio de venta')->minValue(0.01)->live(onBlur: true)
                            ->visible(fn (Get $get) => $get('margin_mode') !== 'amount')
                            ->helperText(fn (?Product $record) => 'Vacío = usa el de la categoría'.($record?->category?->resolvedMarginPercent() !== null ? ' ('.rtrim(rtrim((string) $record->category->resolvedMarginPercent(), '0'), '.').' %)' : ' (sin definir)').'.'),
                        Fields::money('margin_amount', 'Ganancia por unidad')->minValue(1)->live(onBlur: true)
                            ->visible(fn (Get $get) => $get('margin_mode') === 'amount')
                            ->required(fn (Get $get) => $get('margin_mode') === 'amount'),
                        Fields::taxRate('tax_rate', 'IVA de venta')->live()
                            ->helperText('Vacío = usa el de la categoría.'),
                        Fields::money('shipping_included', 'Envío incluido en el precio (por unidad)')->live(onBlur: true)
                            ->helperText('Vacío = el envío se cobra aparte según la zona.'),
                        Fields::money('extra_cost', 'Otros gastos por unidad')->live(onBlur: true),
                    ]),
                Html::make(fn (Get $get, ?Product $record) => self::preview($get, $record)),
            ]);
    }

    /** Variante única del producto (la sección de compra solo aplica si hay una). */
    public static function singleVariant(?Product $record): ?ProductVariant
    {
        if ($record === null) {
            return null;
        }

        $variants = $record->variants()->where('is_active', true)->with('offers')->get();

        return $variants->count() === 1 ? $variants->first() : null;
    }

    private static function preview(Get $get, ?Product $record): HtmlString
    {
        $variant = self::singleVariant($record);

        if ($record === null || $variant === null) {
            return new HtmlString(self::box('<p>Este producto tiene varias variantes: revisa el costo y el precio de cada una en «Variantes y precios».</p>'));
        }

        $record->loadMissing(['organization', 'category.parent']);
        $state = [
            'cost' => $get('pricing.cost'),
            'cost_tax_rate' => $get('pricing.cost_tax_rate'),
            'inbound_cost' => $get('pricing.inbound_cost'),
            'margin_mode' => $get('margin_mode'),
            'margin_percent' => $get('margin_percent'),
            'margin_amount' => $get('margin_amount'),
            'tax_rate' => $get('tax_rate'),
            'shipping_included' => $get('shipping_included'),
            'extra_cost' => $get('extra_cost'),
        ];
        $result = app(PricingPreview::class)->forState($record, $variant, $state);

        if ($result['breakdown'] === null || $result['input'] === null) {
            $reasons = $result['error'] !== null ? [$result['error']] : $result['missing'];

            return new HtmlString(self::box('<p style="font-weight:600">Falta para calcular el precio:</p><ul style="margin-top:6px;padding-left:18px;list-style:disc">'
                .implode('', array_map(fn (string $reason) => '<li>'.e($reason).'</li>', $reasons)).'</ul>'));
        }

        $input = $result['input'];
        $breakdown = $result['breakdown'];
        $supplierTax = $breakdown->unitCost - (int) ceil($input->supplierCost / max(1, $input->unitsPerBasis));
        $published = $variant->price;
        $real = $published !== null ? $breakdown->analyze($published) : null;
        $target = $breakdown->analyze($breakdown->minimumPrice);
        $profitLabel = $input->marginAmount > 0 ? 'Ganancia fija' : 'Ganancia ('.rtrim(rtrim($input->marginPercent, '0'), '.').' % del precio)';

        $rows = [
            ['Precio de compra', $input->supplierCost],
            ['+ IVA del proveedor (costo, IComez no lo descuenta)', $supplierTax],
            ['+ Transporte / recogida', $input->inboundCost],
            ['+ Envío incluido + otros gastos', $input->extraCosts],
            ['+ Empaque y comisión fija (Configuración)', $input->packagingCost + $input->paymentFeeFixed],
        ];

        $html = '<table style="width:100%;font-size:14px;border-collapse:collapse">';

        foreach ($rows as [$label, $amount]) {
            if ($amount !== 0 || $label === 'Precio de compra') {
                $html .= '<tr><td style="padding:4px 0;opacity:.75">'.e($label).'</td><td style="text-align:right">'.Fields::cop($amount).'</td></tr>';
            }
        }

        $html .= '<tr style="border-top:1px solid rgba(127,127,127,.3)"><td style="padding:6px 0;font-weight:600">= Costo total por unidad</td><td style="text-align:right;font-weight:600">'.Fields::cop($breakdown->fixedCosts).'</td></tr>'
            .'<tr><td style="padding:4px 0;opacity:.75">'.e($profitLabel).'</td><td style="text-align:right">'.Fields::cop($target['profit']).'</td></tr>'
            .'<tr><td style="padding:4px 0;opacity:.75">IVA de venta ('.e(rtrim(rtrim($breakdown->appliedTaxRate, '0'), '.') ?: '0').' %)</td><td style="text-align:right">'.Fields::cop($target['tax']).'</td></tr>'
            .'<tr style="border-top:1px solid rgba(127,127,127,.3)"><td style="padding:8px 0;font-weight:700;font-size:16px">Precio sugerido</td><td style="text-align:right;font-weight:700;font-size:18px;color:#22c55e">'.Fields::cop($breakdown->minimumPrice).'</td></tr>'
            .'<tr><td style="padding:4px 0">Precio publicado hoy</td><td style="text-align:right;font-weight:600">'.Fields::cop($published).'</td></tr>';

        if ($real !== null) {
            $color = bccomp($real['margin_percent'], '0', 2) < 0 ? '#f43f5e' : '#22c55e';
            $html .= '<tr><td style="padding:4px 0;opacity:.75">Ganancia real con el precio publicado</td><td style="text-align:right;color:'.$color.'">'
                .Fields::cop($real['profit']).' ('.e($real['margin_percent']).' %)</td></tr>';
        }

        $html .= '</table>'.self::costHistory($variant->costOffer());

        return new HtmlString(self::box($html));
    }

    /** Últimos cambios del precio de compra (historial completo en «Ofertas de proveedores»). */
    private static function costHistory(?SupplierOffer $offer): string
    {
        if ($offer === null) {
            return '';
        }

        $changes = OfferCostChange::query()->where('supplier_offer_id', $offer->id)->latest('created_at')->latest('id')->limit(5)->get();
        $sources = ['manual' => 'manual', 'import' => 'importación', 'sync' => 'sincronización', 'supplier' => 'registrado por el proveedor'];
        if ($changes->isEmpty()) {
            return '';
        }

        $html = '<details style="margin-top:10px"><summary style="cursor:pointer;font-weight:600;font-size:13px">Historial del precio de compra ('.$changes->count().')</summary><ul style="margin-top:4px;font-size:12px;opacity:.8">';

        foreach ($changes as $change) {
            $html .= '<li>'.e($change->created_at?->timezone('America/Bogota')->format('d/m/Y g:i a')).' · '
                .($change->old_cost !== null ? Fields::cop($change->old_cost).' → ' : '').Fields::cop($change->new_cost)
                .' · '.e($sources[$change->source] ?? $change->source).'</li>';
        }

        return $html.'</ul></details>';
    }

    private static function box(string $content): string
    {
        return '<div style="border:1px solid rgba(127,127,127,.25);border-radius:12px;padding:16px 18px">'.$content.'</div>';
    }
}
