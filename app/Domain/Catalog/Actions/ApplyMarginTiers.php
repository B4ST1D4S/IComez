<?php

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\CatalogRuleException;
use App\Domain\Pricing\PriceCalculator;
use App\Domain\Pricing\PricingInput;
use App\Domain\Pricing\VariantPricing;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Ganancia por rangos de costo (ADR-012): a cada producto le pone el % de ganancia del rango
 * en que cae su costo por unidad y le aplica el precio sugerido; si se pide, lo publica.
 *
 * Escalón protegido: como el % baja al pasar de rango, un producto que cuesta un poco más que
 * el límite quedaría más barato que uno que cuesta un poco menos. Con la protección, su
 * ganancia sube lo justo para que su precio no quede por debajo del precio más alto del rango
 * anterior.
 *
 * El % queda guardado en el producto, así que se puede corregir después en su ficha.
 */
class ApplyMarginTiers
{
    /**
     * Rangos recomendados (costo desde, en pesos → % de ganancia sobre el precio de venta).
     *
     * @var list<array{from: int, percent: string}>
     */
    public const DEFAULT_TIERS = [
        ['from' => 0, 'percent' => '62'],
        ['from' => 5_000, 'percent' => '58'],
        ['from' => 10_000, 'percent' => '56'],
        ['from' => 20_000, 'percent' => '52'],
        ['from' => 50_000, 'percent' => '45'],
        ['from' => 100_000, 'percent' => '38'],
        ['from' => 200_000, 'percent' => '35'],
    ];

    private const REASON = 'Ganancia por rangos de costo';

    public function __construct(
        private VariantPricing $pricing,
        private PriceCalculator $calculator,
        private UpdateVariantPrice $updatePrice,
        private ChangeProductStatus $changeStatus,
    ) {}

    /**
     * @param  iterable<Product>  $products
     * @param  list<array{from: int|string, percent: int|string}>  $tiers
     * @return array{priced: int, protected: int, published: int, failed: list<string>}
     */
    public function handle(iterable $products, array $tiers, User $user, bool $protectSteps = true, bool $publish = false): array
    {
        if (! $user->can('products.update') || ! $user->can('prices.update')) {
            throw new CatalogRuleException('No tienes permiso para cambiar la ganancia y los precios.');
        }

        $tiers = self::normalizeTiers($tiers);
        $result = ['priced' => 0, 'protected' => 0, 'published' => 0, 'failed' => []];

        foreach ($products as $product) {
            try {
                $wasProtected = DB::transaction(fn (): bool => $this->applyTo($product, $tiers, $user, $protectSteps));
                $result['priced']++;
                $result['protected'] += $wasProtected ? 1 : 0;
            } catch (CatalogRuleException $exception) {
                $result['failed'][] = $product->code.': '.$exception->getMessage();

                continue;
            }

            // La publicación va aparte: si no se puede publicar, el precio igual queda puesto.
            if ($publish) {
                try {
                    $result['published'] += DB::transaction(fn (): bool => $this->publish($product->refresh(), $user)) ? 1 : 0;
                } catch (CatalogRuleException $exception) {
                    $result['failed'][] = $product->code.' (con precio, sin publicar): '.$exception->getMessage();
                }
            }
        }

        return $result;
    }

    /**
     * Ordena y valida los rangos: el primero empieza en 0 y cada % está entre 1 y 95.
     *
     * @param  list<array{from: int|string, percent: int|string}>  $tiers
     * @return list<array{from: int, percent: string}>
     */
    public static function normalizeTiers(array $tiers): array
    {
        $normalized = [];

        foreach ($tiers as $tier) {
            $from = (int) preg_replace('/\D/', '', (string) $tier['from']);
            $percent = str_replace(',', '.', trim((string) $tier['percent']));

            if (! is_numeric($percent) || (float) $percent < 1 || (float) $percent > 95) {
                throw new CatalogRuleException('Cada rango necesita una ganancia entre 1 % y 95 %.');
            }

            $normalized[$from] = ['from' => $from, 'percent' => bcadd($percent, '0', 4)];
        }

        ksort($normalized);
        $normalized = array_values($normalized);

        if ($normalized === [] || $normalized[0]['from'] !== 0) {
            throw new CatalogRuleException('El primer rango debe empezar en $0.');
        }

        return $normalized;
    }

    /**
     * Índice del rango que corresponde a un costo por unidad.
     *
     * @param  list<array{from: int, percent: string}>  $tiers
     */
    public static function tierIndexFor(int $unitCost, array $tiers): int
    {
        $index = 0;

        foreach ($tiers as $position => $tier) {
            if ($unitCost >= $tier['from']) {
                $index = $position;
            }
        }

        return $index;
    }

    /**
     * @param  list<array{from: int, percent: string}>  $tiers
     * @return bool Si se subió la ganancia por el escalón protegido.
     */
    private function applyTo(Product $product, array $tiers, User $user, bool $protectSteps): bool
    {
        $product->load(['variants.offers', 'organization', 'category.parent']);
        $variant = $product->variants->firstWhere('is_default', true) ?? $product->variants->first();
        $offer = $variant?->costOffer();

        if ($variant === null || $offer === null) {
            throw new CatalogRuleException('No tiene oferta de proveedor con costo.');
        }

        $unitCost = (int) ceil($offer->cost / max(1, $offer->units_per_basis));
        $index = self::tierIndexFor($unitCost, $tiers);
        $percent = $tiers[$index]['percent'];
        $protected = false;

        $product->forceFill(['margin_percent' => $percent, 'margin_amount' => null]);
        $variant->setRelation('product', $product);
        $input = $this->pricing->input($variant);

        if ($input === null) {
            throw new CatalogRuleException('No se puede calcular el precio:', $this->pricing->missingRequirements($variant));
        }

        if ($protectSteps && $index > 0) {
            $floor = $this->calculator->calculate($this->withCostAndMargin($input, $tiers[$index]['from'] - 1, $tiers[$index - 1]['percent']))->minimumPrice;

            if ($this->calculator->calculate($input)->minimumPrice < $floor) {
                $percent = $this->marginReaching($input, $floor, $percent);
                $product->forceFill(['margin_percent' => $percent]);
                $protected = true;
            }
        }

        $product->save();

        foreach ($product->variants->where('is_active', true) as $activeVariant) {
            $activeVariant->setRelation('product', $product);
            $suggested = $this->pricing->breakdown($activeVariant)?->minimumPrice;

            if ($suggested !== null && $activeVariant->price !== $suggested) {
                $this->updatePrice->handle($activeVariant, $suggested, $user, self::REASON);
            }
        }

        return $protected;
    }

    /** Ganancia mínima (4 decimales) con la que el precio llega al piso del rango anterior. */
    private function marginReaching(PricingInput $input, int $floor, string $from): string
    {
        $low = $from;
        $high = '95.0000';

        for ($step = 0; $step < 30 && bccomp(bcsub($high, $low, 4), '0.0001', 4) > 0; $step++) {
            $middle = bcdiv(bcadd($low, $high, 4), '2', 4);

            if ($this->calculator->calculate($this->withCostAndMargin($input, null, $middle))->minimumPrice >= $floor) {
                $high = $middle;
            } else {
                $low = $middle;
            }
        }

        return $high;
    }

    /** Misma entrada con otro costo por unidad (opcional) y otro % de ganancia. */
    private function withCostAndMargin(PricingInput $input, ?int $unitCost, string $marginPercent): PricingInput
    {
        $changes = ['marginPercent' => $marginPercent, 'marginAmount' => 0];

        if ($unitCost !== null) {
            $changes += ['supplierCost' => $unitCost, 'unitsPerBasis' => 1];
        }

        return $input->with($changes);
    }

    /** Aprueba (si hace falta) y publica. Devuelve si quedó publicado ahora. */
    private function publish(Product $product, User $user): bool
    {
        if ($product->status === ProductStatus::Published) {
            return false;
        }

        if (in_array($product->status, [ProductStatus::Imported, ProductStatus::PendingReview], true)) {
            $this->changeStatus->handle($product, ProductStatus::Approved, $user);
        }

        $this->changeStatus->handle($product->refresh(), ProductStatus::Published, $user);

        return true;
    }
}
