<?php

namespace App\Domain\Inventory;

use App\Domain\Catalog\CatalogRuleException;
use App\Enums\InventoryMovementType;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Registra un movimiento del stock propio con bloqueo de fila, para que dos
 * operaciones simultáneas no dejen el stock inconsistente (sección 11).
 */
class RecordInventoryMovement
{
    /**
     * @param  int  $quantity  Con signo para ajustes; positivo para entradas/devoluciones; positivo para salidas (se resta).
     */
    public function handle(ProductVariant $variant, InventoryMovementType $type, int $quantity, User $user, ?string $reason = null): InventoryMovement
    {
        if (! $user->can('inventory.adjust')) {
            throw new CatalogRuleException('No tienes permiso para mover inventario.');
        }

        if ($quantity === 0) {
            throw new CatalogRuleException('La cantidad no puede ser cero.');
        }

        $delta = match ($type) {
            InventoryMovementType::Entry, InventoryMovementType::Return => abs($quantity),
            InventoryMovementType::Exit => -abs($quantity),
            InventoryMovementType::Adjustment => $quantity,
        };

        if ($type === InventoryMovementType::Adjustment && blank($reason)) {
            throw new CatalogRuleException('Los ajustes de inventario requieren un motivo.');
        }

        return DB::transaction(function () use ($variant, $type, $delta, $user, $reason) {
            /** @var ProductVariant $locked */
            $locked = ProductVariant::query()->whereKey($variant->id)->lockForUpdate()->firstOrFail();
            $newStock = $locked->own_stock + $delta;

            if ($newStock < $locked->reserved_stock) {
                throw new CatalogRuleException("Stock insuficiente: hay {$locked->own_stock} unidades y {$locked->reserved_stock} están reservadas.");
            }

            $locked->forceFill(['own_stock' => $newStock])->save();
            $variant->own_stock = $newStock;

            $movement = new InventoryMovement([
                'product_variant_id' => $locked->id,
                'type' => $type,
                'quantity' => $delta,
                'stock_after' => $newStock,
                'reason' => $reason,
                'user_id' => $user->id,
            ]);
            // La organización del movimiento es siempre la de la variante.
            $movement->forceFill(['organization_id' => $locked->organization_id])->save();

            return $movement;
        });
    }
}
