<?php

use App\Domain\Catalog\CatalogRuleException;
use App\Domain\Inventory\RecordInventoryMovement;
use App\Enums\InventoryMovementType;
use App\Models\InventoryMovement;
use App\Models\ProductVariant;

it('registra entradas y salidas del stock propio con saldo', function () {
    $user = actingAsRole('inventory');
    $variant = ProductVariant::factory()->create();
    $action = app(RecordInventoryMovement::class);

    $action->handle($variant, InventoryMovementType::Entry, 10, $user);
    $movement = $action->handle($variant, InventoryMovementType::Exit, 3, $user);

    expect($variant->fresh()->own_stock)->toBe(7)
        ->and($movement->quantity)->toBe(-3)
        ->and($movement->stock_after)->toBe(7)
        ->and(InventoryMovement::query()->count())->toBe(2);
});

it('no deja el stock propio en negativo', function () {
    $user = actingAsRole('inventory');
    $variant = ProductVariant::factory()->create();

    app(RecordInventoryMovement::class)->handle($variant, InventoryMovementType::Exit, 1, $user);
})->throws(CatalogRuleException::class, 'Stock insuficiente');

it('exige motivo para los ajustes', function () {
    $user = actingAsRole('inventory');

    app(RecordInventoryMovement::class)->handle(ProductVariant::factory()->create(), InventoryMovementType::Adjustment, 5, $user);
})->throws(CatalogRuleException::class, 'motivo');

it('ventas no puede mover inventario', function () {
    $user = actingAsRole('sales');

    app(RecordInventoryMovement::class)->handle(ProductVariant::factory()->create(), InventoryMovementType::Entry, 5, $user);
})->throws(CatalogRuleException::class, 'permiso');
