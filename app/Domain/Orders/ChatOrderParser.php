<?php

namespace App\Domain\Orders;

use App\Models\Product;

/**
 * Lee el mensaje que el cliente envía con «Terminar por WhatsApp» (ADR-013) y devuelve
 * los productos y cantidades para registrar el pedido en el panel sin buscarlos.
 * Reconoce líneas como «• 2 × Hada Voladora 802 (PROD-000123) — $26.000».
 */
final class ChatOrderParser
{
    /**
     * @return array{items: list<array{product_variant_id: int, quantity: int}>, unknown: list<string>}
     */
    public static function parse(string $message): array
    {
        preg_match_all('/(\d{1,3})\s*[×xX]\s*.*?\((PROD-\d+)\)/u', $message, $matches, PREG_SET_ORDER);

        $quantities = [];

        foreach ($matches as [, $quantity, $code]) {
            $quantities[$code] = ($quantities[$code] ?? 0) + (int) $quantity;
        }

        if ($quantities === []) {
            return ['items' => [], 'unknown' => []];
        }

        $products = Product::query()
            ->whereIn('code', array_keys($quantities))
            ->with(['variants' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('id')])
            ->get()
            ->keyBy('code');

        $items = [];
        $unknown = [];

        foreach ($quantities as $code => $quantity) {
            $variant = $products->get($code)?->variants->first();

            if ($variant === null) {
                $unknown[] = $code;

                continue;
            }

            $items[] = ['product_variant_id' => $variant->id, 'quantity' => max(1, $quantity)];
        }

        return ['items' => $items, 'unknown' => $unknown];
    }
}
