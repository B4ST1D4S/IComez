<?php

namespace App\Domain\Catalog;

use App\Domain\Catalog\Actions\UpdateVariantPrice;
use App\Domain\Pricing\InvalidPricingException;
use App\Domain\Pricing\VariantPricing;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Promociones por porcentaje (ADR-021). Al activarse, el precio normal queda como
 * «precio antes» (la tienda muestra tachado y -X %) y el precio baja el %; nunca por
 * debajo del costo. Con fechas, empieza y termina sola (icomez:automation cada 5 min) y
 * al terminar vuelve al precio normal. Todo cambio de precio queda en el historial.
 */
class ProductPromotions
{
    public const REASON_START = 'Promoción';

    public const REASON_END = 'Fin de la promoción';

    public function __construct(private UpdateVariantPrice $prices, private VariantPricing $pricing) {}

    /**
     * Pone en promoción las variantes activas con precio de los productos.
     *
     * @param  iterable<Product>  $products
     * @return array{applied: int, scheduled: int, adjusted: int, skipped: int}
     */
    public function apply(iterable $products, string $percent, ?CarbonInterface $startsAt, ?CarbonInterface $endsAt, User $user): array
    {
        $this->authorize($user);

        if (bccomp($percent, '1', 4) < 0 || bccomp($percent, '90', 4) > 0) {
            throw new CatalogRuleException('El descuento debe estar entre 1 % y 90 %.');
        }

        if ($endsAt !== null && $endsAt->lte($startsAt ?? now())) {
            throw new CatalogRuleException('La fecha de fin debe ser posterior al inicio.');
        }

        $result = ['applied' => 0, 'scheduled' => 0, 'adjusted' => 0, 'skipped' => 0];

        foreach ($products as $product) {
            foreach ($this->variants($product) as $variant) {
                try {
                    DB::transaction(function () use ($variant, $percent, $startsAt, $endsAt, $user, &$result): void {
                        if ($variant->hasActivePromotion()) {
                            $this->restore($variant, $user);
                        }

                        $variant->forceFill([
                            'promotion_percent' => $percent,
                            'promotion_starts_at' => $startsAt,
                            'promotion_ends_at' => $endsAt,
                        ])->save();

                        if ($startsAt !== null && $startsAt->isFuture()) {
                            $result['scheduled']++;

                            return;
                        }

                        $outcome = $this->activate($variant, $user);
                        $result[$outcome]++;
                    });
                } catch (CatalogRuleException|InvalidPricingException) {
                    // Esta variante queda como estaba; las demás siguen.
                    $result['skipped']++;
                }
            }
        }

        return $result;
    }

    /**
     * Quita la promoción (activa o programada) y vuelve al precio normal.
     *
     * @param  iterable<Product>  $products
     * @return int Variantes que tenían promoción.
     */
    public function remove(iterable $products, User $user): int
    {
        $this->authorize($user);
        $removed = 0;

        foreach ($products as $product) {
            foreach ($product->variants()->whereNotNull('promotion_percent')->get() as $variant) {
                DB::transaction(fn () => $this->restore($variant->setRelation('product', $product), $user));
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * Arranca las promociones programadas que ya empezaron y termina las vencidas.
     *
     * @return array{started: int, ended: int}
     */
    public function syncScheduled(): array
    {
        $result = ['started' => 0, 'ended' => 0];

        $ending = ProductVariant::query()->with('product')
            ->whereNotNull('promotion_regular_price')
            ->whereNotNull('promotion_ends_at')
            ->where('promotion_ends_at', '<=', now())
            ->get();

        foreach ($ending as $variant) {
            DB::transaction(fn () => $this->restore($variant, null));
            $result['ended']++;
        }

        $starting = ProductVariant::query()->with('product')
            ->whereNotNull('promotion_percent')
            ->whereNull('promotion_regular_price')
            ->where(fn ($query) => $query->whereNull('promotion_starts_at')->orWhere('promotion_starts_at', '<=', now()))
            ->where(fn ($query) => $query->whereNull('promotion_ends_at')->orWhere('promotion_ends_at', '>', now()))
            ->get();

        foreach ($starting as $variant) {
            $outcome = DB::transaction(fn () => $this->activate($variant, null));

            if ($outcome !== 'skipped') {
                $result['started']++;
            }
        }

        return $result;
    }

    /**
     * Precio de promoción: el % sobre el precio normal, con el redondeo de la tienda y
     * nunca bajo el costo. price = null si no se puede bajar sin pérdida.
     *
     * @return array{price: ?int, adjusted: bool}
     */
    public function promotionalPrice(ProductVariant $variant, int $regularPrice, string $percent): array
    {
        $discounted = bcdiv(bcmul((string) $regularPrice, bcsub('100', $percent, 4), 4), '100', 4);
        $price = $variant->product->organization->price_rounding->apply((int) bcadd($discounted, '0.9999', 0));

        try {
            $floor = $this->pricing->breakdown($variant)?->breakEvenPrice();
        } catch (InvalidPricingException) {
            $floor = null;
        }

        $adjusted = $floor !== null && $price < $floor;
        $price = $adjusted ? $floor : $price;

        return ['price' => $price < $regularPrice ? $price : null, 'adjusted' => $adjusted];
    }

    /** @return 'applied'|'adjusted'|'skipped' */
    private function activate(ProductVariant $variant, ?User $user): string
    {
        $regular = (int) $variant->price;
        $percent = (string) $variant->promotion_percent;
        ['price' => $price, 'adjusted' => $adjusted] = $this->promotionalPrice($variant, $regular, $percent);

        if ($price === null) {
            // No se puede bajar sin vender con pérdida: no queda en promoción.
            $variant->forceFill(['promotion_percent' => null, 'promotion_starts_at' => null, 'promotion_ends_at' => null])->save();

            return 'skipped';
        }

        $this->prices->promotional($variant, $price, $user, self::REASON_START.' -'.self::percentLabel($percent));
        $variant->forceFill(['compare_at_price' => $regular, 'promotion_regular_price' => $regular])->save();

        return $adjusted ? 'adjusted' : 'applied';
    }

    /** Vuelve al precio normal y borra la promoción. Si el costo subió, no queda bajo el mínimo. */
    private function restore(ProductVariant $variant, ?User $user): void
    {
        $regular = $variant->promotion_regular_price;

        if ($regular !== null) {
            try {
                $minimum = $this->pricing->breakdown($variant)?->minimumPrice;
            } catch (InvalidPricingException) {
                $minimum = null;
            }

            $target = $minimum !== null ? max($regular, $minimum) : $regular;
            $this->prices->promotional($variant, $target, $user, self::REASON_END);
        }

        $variant->forceFill([
            'compare_at_price' => $regular !== null ? null : $variant->compare_at_price,
            'promotion_percent' => null,
            'promotion_starts_at' => null,
            'promotion_ends_at' => null,
            'promotion_regular_price' => null,
        ])->save();
    }

    /** @return iterable<ProductVariant> */
    private function variants(Product $product): iterable
    {
        return $product->variants()->where('is_active', true)->whereNotNull('price')->get()
            ->each(fn (ProductVariant $variant) => $variant->setRelation('product', $product));
    }

    private function authorize(User $user): void
    {
        if (! $user->can('prices.update') || ! $user->can('prices.below_minimum')) {
            throw new CatalogRuleException('No tienes permiso para poner promociones (cambiar precios y vender bajo el mínimo).');
        }
    }

    public static function percentLabel(string $percent): string
    {
        return rtrim(rtrim($percent, '0'), '.').' %';
    }
}
