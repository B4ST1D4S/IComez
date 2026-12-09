<?php

namespace App\Domain\Sales;

use App\Models\ProductVariant;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Builder;

/**
 * Carrito de la tienda guardado en la sesión: solo variante y cantidad. Precios,
 * nombres y disponibilidad se leen siempre de la base de datos (nunca del navegador).
 */
class Cart
{
    public const MAX_QUANTITY_PER_LINE = 20;

    public const MAX_LINES = 30;

    private const SESSION_KEY = 'store.cart';

    public function __construct(private Session $session) {}

    /** @return array<int, int> variante => cantidad */
    public function items(): array
    {
        $items = $this->session->get(self::SESSION_KEY, []);

        return is_array($items) ? array_filter($items, fn ($quantity) => is_int($quantity) && $quantity > 0) : [];
    }

    public function add(int $variantId, int $quantity = 1): void
    {
        $items = $this->items();

        if (! isset($items[$variantId]) && count($items) >= self::MAX_LINES) {
            return;
        }

        $items[$variantId] = $this->clamp(($items[$variantId] ?? 0) + $quantity);
        $this->session->put(self::SESSION_KEY, $items);
    }

    public function update(int $variantId, int $quantity): void
    {
        $items = $this->items();

        if ($quantity <= 0) {
            unset($items[$variantId]);
        } elseif (isset($items[$variantId])) {
            $items[$variantId] = $this->clamp($quantity);
        }

        $this->session->put(self::SESSION_KEY, $items);
    }

    public function remove(int $variantId): void
    {
        $this->update($variantId, 0);
    }

    public function clear(): void
    {
        $this->session->forget(self::SESSION_KEY);
    }

    public function count(): int
    {
        return array_sum($this->items());
    }

    /**
     * Líneas resueltas contra la base de datos. Quita del carrito lo que ya no existe
     * o dejó de estar publicado.
     *
     * @return list<CartLine>
     */
    public function lines(): array
    {
        $items = $this->items();

        if ($items === []) {
            return [];
        }

        $variants = ProductVariant::query()
            ->whereKey(array_keys($items))
            ->where('is_active', true)
            ->whereHas('product', fn (Builder $query) => $query->visibleInStore())
            ->with(['product.images', 'product.organization', 'offers'])
            ->get()
            ->keyBy('id');

        $lines = [];

        foreach ($items as $variantId => $quantity) {
            $variant = $variants->get($variantId);

            if (! $variant instanceof ProductVariant || $variant->price === null) {
                $this->remove($variantId);

                continue;
            }

            $lines[] = new CartLine($variant, $quantity);
        }

        return $lines;
    }

    /** @param list<CartLine> $lines */
    public static function subtotal(array $lines): int
    {
        return array_sum(array_map(fn (CartLine $line) => $line->total(), $lines));
    }

    private function clamp(int $quantity): int
    {
        return max(1, min(self::MAX_QUANTITY_PER_LINE, $quantity));
    }
}
