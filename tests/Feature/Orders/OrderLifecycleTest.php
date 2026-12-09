<?php

use App\Domain\Orders\Actions\ChangeLogisticsStatus;
use App\Domain\Orders\Actions\ChangeOrderStatus;
use App\Domain\Orders\Actions\RegisterPayment;
use App\Domain\Orders\Actions\ReviewPayment;
use App\Domain\Orders\OrderRuleException;
use App\Enums\InventoryMovementType;
use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentStatus;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\User;

function confirmOrder(Order $order, User $user): Order
{
    // Lo que sale completo del stock propio ya llega confirmado (ADR-018).
    return $order->fresh()->status === OrderStatus::Pending
        ? app(ChangeOrderStatus::class)->handle($order, OrderStatus::Confirmed, $user)
        : $order->fresh();
}

function moveLogistics(Order $order, User $user, LogisticsStatus ...$statuses): Order
{
    foreach ($statuses as $status) {
        if ($status === LogisticsStatus::Dispatched && ! $order->shipments()->exists()) {
            withGuide($order);
        }

        $order = app(ChangeLogisticsStatus::class)->handle($order, $status, $user);
    }

    return $order;
}

function payInFull(Order $order, User $user): void
{
    $payment = app(RegisterPayment::class)->handle($order, PaymentMethod::BankTransfer, $order->total, $user, 'TRX-123');
    app(ReviewPayment::class)->handle($payment, true, $user);
}

it('recorre el flujo completo y descuenta el stock propio al completar', function () {
    $user = actingAsRole('admin', ['is_vat_responsible' => true]);
    $variant = sellableVariant(ownStock: 4);
    $order = placeOrder([$variant->id => 3]);

    // Todo sale del stock propio: no hay a quién preguntar, se confirma solo.
    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed);
    confirmOrder($order, $user);
    moveLogistics($order, $user, LogisticsStatus::Preparing);

    expect($order->fresh()->status)->toBe(OrderStatus::InProgress);

    moveLogistics($order, $user, LogisticsStatus::Dispatched, LogisticsStatus::Delivered);
    payInFull($order, $user);

    // Entregado y pagado: se completa solo al aprobar el pago.
    $order = $order->fresh();

    $variant->refresh();
    $movement = InventoryMovement::query()->sole();

    expect($order->status)->toBe(OrderStatus::Completed)
        ->and($order->completed_at)->not->toBeNull()
        ->and($variant->own_stock)->toBe(1)
        ->and($variant->reserved_stock)->toBe(0)
        ->and($movement->type)->toBe(InventoryMovementType::Exit)
        ->and($movement->quantity)->toBe(-3)
        ->and($order->statusChanges()->count())->toBeGreaterThanOrEqual(7);
});

it('no completa un pedido sin entrega o sin pago completo', function () {
    $user = actingAsRole('admin');
    $order = placeOrder([sellableVariant()->id => 1]);
    confirmOrder($order, $user);
    moveLogistics($order, $user, LogisticsStatus::Preparing);

    app(ChangeOrderStatus::class)->handle($order->fresh(), OrderStatus::Completed, $user);
})->throws(OrderRuleException::class, 'no figura como entregado');

it('no despacha un pedido sin confirmar', function () {
    $user = actingAsRole('admin');
    $order = placeOrder([sellableVariant()->id => 1]);

    moveLogistics($order, $user, LogisticsStatus::Preparing);
})->throws(OrderRuleException::class, 'Primero confirma');

it('cancelar exige motivo y libera las reservas', function () {
    $user = actingAsRole('operations');
    $variant = sellableVariant(ownStock: 2);
    $order = placeOrder([$variant->id => 2]);

    expect($variant->fresh()->reserved_stock)->toBe(2);
    expect(fn () => app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled, $user))
        ->toThrow(OrderRuleException::class, 'motivo');

    app(ChangeOrderStatus::class)->handle($order, OrderStatus::Cancelled, $user, 'El cliente desistió');

    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($order->fresh()->cancellation_reason)->toBe('El cliente desistió')
        ->and($variant->fresh()->reserved_stock)->toBe(0);
});

it('no cancela pedidos despachados ni con pagos aprobados', function () {
    $user = actingAsRole('admin');

    $dispatched = placeOrder([sellableVariant()->id => 1]);
    confirmOrder($dispatched, $user);
    moveLogistics($dispatched, $user, LogisticsStatus::Preparing, LogisticsStatus::Dispatched);

    expect(fn () => app(ChangeOrderStatus::class)->handle($dispatched->fresh(), OrderStatus::Cancelled, $user, 'x'))
        ->toThrow(OrderRuleException::class, 'despachado');

    $paid = placeOrder([sellableVariant()->id => 1], phone: '573009998877');
    confirmOrder($paid, $user);
    payInFull($paid, $user);

    expect(fn () => app(ChangeOrderStatus::class)->handle($paid->fresh(), OrderStatus::Cancelled, $user, 'x'))
        ->toThrow(OrderRuleException::class, 'pagos aprobados');
});

it('respeta los permisos por rol', function (string $role, bool $canConfirm) {
    $user = actingAsRole($role);
    $order = placeOrder([sellableVariant()->id => 1]);

    if (! $canConfirm) {
        $this->expectException(OrderRuleException::class);
    }

    confirmOrder($order, $user);

    expect($order->fresh()->status)->toBe(OrderStatus::Confirmed);
})->with([
    'ventas confirma' => ['sales', true],
    'operaciones confirma' => ['operations', true],
    'atención al cliente no' => ['customer_service', false],
    'inventario no' => ['inventory', false],
]);

it('un pago queda por verificar y solo cambia el estado financiero al aprobarse', function () {
    $user = actingAsRole('admin');
    $order = placeOrder([sellableVariant(price: 100_000)->id => 1]);

    $payment = app(RegisterPayment::class)->handle($order, PaymentMethod::BankTransfer, 50_000, $user, 'NEQUI-555');

    expect($payment->status)->toBe(PaymentRecordStatus::PendingReview)
        ->and($order->fresh()->payment_status)->toBe(PaymentStatus::Unpaid);

    app(ReviewPayment::class)->handle($payment, true, $user);

    expect($order->fresh()->payment_status)->toBe(PaymentStatus::PartiallyPaid)
        ->and($order->fresh()->balanceDue())->toBe(58_000);

    expect(fn () => app(ReviewPayment::class)->handle($payment->fresh(), true, $user))
        ->toThrow(OrderRuleException::class, 'ya fue revisado');
});

it('valida comprobante, saldo y motivo de rechazo', function () {
    $user = actingAsRole('admin');
    $order = placeOrder([sellableVariant(price: 100_000)->id => 1]);

    expect(fn () => app(RegisterPayment::class)->handle($order, PaymentMethod::BankTransfer, 10_000, $user))
        ->toThrow(OrderRuleException::class, 'comprobante')
        ->and(fn () => app(RegisterPayment::class)->handle($order, PaymentMethod::Cash, 999_999, $user))
        ->toThrow(OrderRuleException::class, 'saldo pendiente')
        ->and(fn () => app(RegisterPayment::class)->handle($order, PaymentMethod::Gateway, 10_000, $user))
        ->toThrow(OrderRuleException::class, 'pasarela');

    $payment = app(RegisterPayment::class)->handle($order, PaymentMethod::Cash, 10_000, $user);

    expect(fn () => app(ReviewPayment::class)->handle($payment, false, $user))
        ->toThrow(OrderRuleException::class, 'por qué');

    app(ReviewPayment::class)->handle($payment, false, $user, 'No llegó a la cuenta');

    expect($payment->fresh()->status)->toBe(PaymentRecordStatus::Rejected)
        ->and($order->fresh()->payment_status)->toBe(PaymentStatus::Unpaid);
});

it('ventas registra pagos pero solo finanzas los aprueba', function () {
    $sales = actingAsRole('sales');
    $order = placeOrder([sellableVariant()->id => 1]);
    $payment = app(RegisterPayment::class)->handle($order, PaymentMethod::Cash, 10_000, $sales);

    expect(fn () => app(ReviewPayment::class)->handle($payment, true, $sales))
        ->toThrow(OrderRuleException::class, 'permiso');

    $finance = User::factory()->create(['organization_id' => $sales->organization_id]);
    $finance->assignRole('finance');
    app(ReviewPayment::class)->handle($payment, true, $finance);

    expect($payment->fresh()->status)->toBe(PaymentRecordStatus::Approved);
});
