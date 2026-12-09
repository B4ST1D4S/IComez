<?php

namespace App\Domain\Sales;

use App\Models\ProductVariant;

/**
 * Línea del carrito con datos actuales de la base de datos. No expone costos.
 */
final readonly class CartLine
{
    public function __construct(public ProductVariant $variant, public int $quantity) {}

    public function unitPrice(): int
    {
        return (int) $this->variant->price;
    }

    public function total(): int
    {
        return $this->unitPrice() * $this->quantity;
    }

    public function isSellable(): bool
    {
        return $this->variant->isSellable();
    }
}
