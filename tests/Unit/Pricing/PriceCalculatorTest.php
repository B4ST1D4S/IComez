<?php

use App\Domain\Pricing\InvalidPricingException;
use App\Domain\Pricing\PriceCalculator;
use App\Domain\Pricing\PricingInput;
use App\Enums\PriceRounding;

/**
 * Crea una entrada con valores neutros que cada prueba sobrescribe.
 *
 * @param  array<string, mixed>  $overrides
 */
function pricingInput(array $overrides = []): PricingInput
{
    return new PricingInput(...array_merge([
        'supplierCost' => 105000,
        'unitsPerBasis' => 1,
        'supplierTaxRate' => '0',
        'inboundCost' => 0,
        'packagingCost' => 0,
        'paymentFeeFixed' => 0,
        'paymentFeePercent' => '0',
        'sellerCommissionPercent' => '0',
        'otherPercent' => '0',
        'marginPercent' => '25',
        'saleTaxRate' => '0',
        'isVatResponsible' => false,
        'rounding' => PriceRounding::None,
    ], $overrides));
}

it('reproduce el ejemplo simple del documento: $105.000 al 25 % → $140.000', function () {
    $result = (new PriceCalculator)->calculate(pricingInput());

    expect($result->minimumPrice)->toBe(140000)
        ->and($result->analyze(140000)['margin_percent'])->toBe('25.00');
});

it('incluye los costos porcentuales: pasarela 3 % y comisión 5 % → $156.717', function () {
    $result = (new PriceCalculator)->calculate(pricingInput([
        'paymentFeePercent' => '3',
        'sellerCommissionPercent' => '5',
    ]));

    // 105.000 / 0,67 = 156.716,42 → se redondea hacia arriba para no perder margen.
    expect($result->minimumPrice)->toBe(156717)
        ->and($result->analyze(156717)['margin_percent'])->toBe('25.00')
        // Con la fórmula simple el margen real cae al 17 %, como advierte el documento.
        ->and($result->analyze(140000)['margin_percent'])->toBe('17.00');
});

it('agrega el IVA de venta cuando IComez es responsable y mantiene el margen sobre el ingreso sin IVA', function () {
    $result = (new PriceCalculator)->calculate(pricingInput([
        'supplierCost' => 100000,
        'supplierTaxRate' => '19',
        'saleTaxRate' => '19',
        'isVatResponsible' => true,
        'marginPercent' => '20',
    ]));

    // El IVA del proveedor es descontable: costo = 100.000. R = 100.000 / 0,8 = 125.000; P = 148.750.
    expect($result->unitCost)->toBe(100000)
        ->and($result->minimumPrice)->toBe(148750)
        ->and($result->analyze(148750))->toMatchArray(['revenue' => 125000, 'tax' => 23750, 'margin_percent' => '20.00']);
});

it('suma el IVA del proveedor al costo cuando IComez no es responsable de IVA', function () {
    $result = (new PriceCalculator)->calculate(pricingInput([
        'supplierCost' => 100000,
        'supplierTaxRate' => '19',
        'saleTaxRate' => '19',
        'isVatResponsible' => false,
        'marginPercent' => '20',
    ]));

    // Costo = 119.000; sin IVA de venta: P = 119.000 / 0,8 = 148.750.
    expect($result->unitCost)->toBe(119000)
        ->and($result->appliedTaxRate)->toBe('0')
        ->and($result->minimumPrice)->toBe(148750);
});

it('aplica la pasarela sobre el total con IVA', function () {
    $result = (new PriceCalculator)->calculate(pricingInput([
        'supplierCost' => 100000,
        'saleTaxRate' => '19',
        'isVatResponsible' => true,
        'marginPercent' => '20',
        'paymentFeePercent' => '3',
    ]));

    // R = 100.000 / (1 − 0,20 − 0,03 × 1,19) = 130.838,68; P = R × 1,19 = 155.698,03 → 155.699.
    expect($result->minimumPrice)->toBe(155699)
        ->and($result->analyze($result->minimumPrice)['margin_percent'])->toBe('20.00');
});

it('convierte el costo por caja en costo por unidad', function () {
    $result = (new PriceCalculator)->calculate(pricingInput([
        'supplierCost' => 120000,
        'unitsPerBasis' => 12,
        'marginPercent' => '50',
    ]));

    expect($result->unitCost)->toBe(10000)
        ->and($result->minimumPrice)->toBe(20000);
});

it('suma transporte, empaque y el fijo de la pasarela a los costos fijos', function () {
    $result = (new PriceCalculator)->calculate(pricingInput([
        'supplierCost' => 50000,
        'inboundCost' => 3000,
        'packagingCost' => 1500,
        'paymentFeeFixed' => 500,
        'marginPercent' => '0',
    ]));

    expect($result->fixedCosts)->toBe(55000)
        ->and($result->minimumPrice)->toBe(55000);
});

it('redondea hacia arriba según la regla configurada', function (PriceRounding $rounding, int $expected) {
    $result = (new PriceCalculator)->calculate(pricingInput([
        'paymentFeePercent' => '3',
        'sellerCommissionPercent' => '5',
        'rounding' => $rounding,
    ]));

    expect($result->minimumPrice)->toBe($expected);
})->with([
    'sin redondeo' => [PriceRounding::None, 156717],
    'a $100' => [PriceRounding::To100, 156800],
    'a $1.000' => [PriceRounding::To1000, 157000],
    'terminación 900' => [PriceRounding::Ending900, 156900],
]);

it('la terminación 900 nunca baja el precio', function () {
    expect(PriceRounding::Ending900->apply(156901))->toBe(157900)
        ->and(PriceRounding::Ending900->apply(156900))->toBe(156900)
        ->and(PriceRounding::Ending900->apply(100))->toBe(900);
});

it('rechaza margen más porcentajes iguales o mayores al 100 %', function () {
    (new PriceCalculator)->calculate(pricingInput([
        'marginPercent' => '90',
        'paymentFeePercent' => '10',
    ]));
})->throws(InvalidPricingException::class);

it('rechaza porcentajes negativos o no numéricos', function (string $field, string $value) {
    (new PriceCalculator)->calculate(pricingInput([$field => $value]));
})->throws(InvalidPricingException::class)->with([
    ['marginPercent', '-5'],
    ['saleTaxRate', 'abc'],
]);

it('detecta precios por debajo del mínimo', function () {
    $result = (new PriceCalculator)->calculate(pricingInput());

    expect($result->isBelowMinimum(139999))->toBeTrue()
        ->and($result->isBelowMinimum(140000))->toBeFalse();
});

it('calcula el ejemplo de ViralTech: $29.000 sin IVA al 30 % sobre el precio de venta → $41.429', function () {
    $result = (new PriceCalculator)->calculate(pricingInput(['supplierCost' => 29000, 'marginPercent' => '30']));

    expect($result->minimumPrice)->toBe(41429);
});

it('con ganancia fija en pesos suma la ganancia al costo y a los gastos', function () {
    $result = (new PriceCalculator)->calculate(pricingInput([
        'supplierCost' => 29000, 'marginPercent' => '0', 'marginAmount' => 8000, 'extraCosts' => 5000,
    ]));

    expect($result->minimumPrice)->toBe(42000)
        ->and($result->fixedCosts)->toBe(34000)
        ->and($result->analyze(42000)['profit'])->toBe(8000);
});

it('suma el envío incluido y otros gastos por unidad antes de aplicar el margen', function () {
    $result = (new PriceCalculator)->calculate(pricingInput(['supplierCost' => 29000, 'marginPercent' => '30', 'extraCosts' => 6000]));

    expect($result->fixedCosts)->toBe(35000)
        ->and($result->minimumPrice)->toBe(50000);
});
