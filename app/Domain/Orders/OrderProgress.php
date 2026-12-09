<?php

namespace App\Domain\Orders;

use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentStatus;
use App\Enums\SupplierConfirmationStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Shipment;
use App\Models\SupplierConfirmation;

/**
 * Línea de progreso del pedido para el panel: qué pasos van, cuál sigue y qué debe hacer
 * el equipo. Solo lee el estado; no cambia nada.
 *
 * Cada paso es «done» (hecho), «current» (en curso), «waiting» (no bloquea, por ejemplo el
 * cobro contra entrega), «blocked» (requiere atención) o «todo» (aún no).
 *
 * @phpstan-type Step array{key: string, label: string, state: 'done'|'current'|'waiting'|'blocked'|'todo', detail: ?string}
 * @phpstan-type Progress array{steps: list<Step>, done: int, total: int, percent: int, headline: string, next: ?string, tone: 'success'|'warning'|'danger'|'info'|'gray'}
 */
final class OrderProgress
{
    /** @return Progress */
    public static function for(Order $order): array
    {
        $order->loadMissing(['supplierConfirmations.supplier', 'shipments', 'delivery.courier', 'payments']);

        if ($order->status === OrderStatus::Cancelled) {
            return self::cancelled($order);
        }

        $steps = [
            self::step('received', 'Recibido', 'done', $order->placed_at->timezone('America/Bogota')->format('d/m g:i a')),
            self::confirmationStep($order),
            self::paymentStep($order),
            self::preparingStep($order),
            self::dispatchStep($order),
            self::deliveryStep($order),
            self::step('completed', 'Completado', $order->status === OrderStatus::Completed ? 'done' : 'todo',
                $order->completed_at?->timezone('America/Bogota')->format('d/m g:i a')),
        ];

        $steps = self::markCurrent($steps);
        $done = count(array_filter($steps, fn (array $step) => $step['state'] === 'done'));
        $total = count($steps);
        [$headline, $next, $tone] = self::summary($order, $steps);

        return [
            'steps' => $steps,
            'done' => $done,
            'total' => $total,
            'percent' => intdiv(100 * $done, $total),
            'headline' => $headline,
            'next' => $next,
            'tone' => $tone,
        ];
    }

    /** @return Step */
    private static function confirmationStep(Order $order): array
    {
        if ($order->status !== OrderStatus::Pending && $order->status !== OrderStatus::Draft) {
            return self::step('confirmed', 'Confirmado', 'done', $order->confirmed_at?->timezone('America/Bogota')->format('d/m g:i a'));
        }

        $confirmations = $order->supplierConfirmations;
        $missing = $confirmations->filter(fn (SupplierConfirmation $confirmation) => in_array($confirmation->status, [SupplierConfirmationStatus::Partial, SupplierConfirmationStatus::Unavailable], true));

        if ($missing->isNotEmpty()) {
            return self::step('confirmed', 'Confirmado', 'blocked', 'Sin existencia: '.$missing->map(fn (SupplierConfirmation $confirmation) => $confirmation->supplier->name)->implode(', '));
        }

        $waiting = $confirmations->filter(fn (SupplierConfirmation $confirmation) => $confirmation->status === SupplierConfirmationStatus::Pending);

        if ($waiting->isNotEmpty()) {
            return self::step('confirmed', 'Confirmado', 'current', 'Esperando a '.$waiting->map(fn (SupplierConfirmation $confirmation) => $confirmation->supplier->name)->implode(', '));
        }

        return self::step('confirmed', 'Confirmado', 'current', 'Por confirmar');
    }

    /** @return Step */
    private static function paymentStep(Order $order): array
    {
        $toReview = $order->payments->filter(fn (Payment $payment) => $payment->status === PaymentRecordStatus::PendingReview)->count();

        return match (true) {
            $order->payment_status === PaymentStatus::Paid => self::step('paid', 'Pagado', 'done', $order->payment_method->getLabel()),
            $order->payment_status === PaymentStatus::Refunded, $order->payment_status === PaymentStatus::PartiallyRefunded => self::step('paid', 'Pagado', 'blocked', $order->payment_status->getLabel()),
            $toReview > 0 => self::step('paid', 'Pagado', 'current', $toReview === 1 ? 'Pago por verificar' : "{$toReview} pagos por verificar"),
            $order->payment_status === PaymentStatus::DepositReceived, $order->payment_status === PaymentStatus::PartiallyPaid => self::step('paid', 'Pagado', 'current', 'Abono · saldo por cobrar'),
            $order->payment_method === PaymentMethod::CashOnDelivery => self::step('paid', 'Pagado', 'waiting', 'Se cobra al entregar'),
            default => self::step('paid', 'Pagado', 'todo', 'Sin pago'),
        };
    }

    /** @return Step */
    private static function preparingStep(Order $order): array
    {
        return match ($order->logistics_status) {
            LogisticsStatus::PendingDispatch => self::step('preparing', 'Preparando', 'todo', null),
            LogisticsStatus::Preparing => self::step('preparing', 'Preparando', 'current', 'Alistando el pedido'),
            default => self::step('preparing', 'Preparando', 'done', null),
        };
    }

    /** @return Step */
    private static function dispatchStep(Order $order): array
    {
        $guide = $order->shipments->first(fn (Shipment $shipment) => $shipment->kind === 'outbound');
        $detail = $guide instanceof Shipment
            ? $guide->carrier.' · '.$guide->tracking_number
            : ($order->delivery?->courier !== null ? 'Mensajero: '.$order->delivery->courier->name : null);

        return match ($order->logistics_status) {
            LogisticsStatus::PendingDispatch, LogisticsStatus::Preparing => self::step('dispatched', 'Despachado', 'todo', $detail),
            default => self::step('dispatched', 'Despachado', 'done', $detail),
        };
    }

    /** @return Step */
    private static function deliveryStep(Order $order): array
    {
        return match ($order->logistics_status) {
            LogisticsStatus::Delivered => self::step('delivered', 'Entregado', 'done', $order->delivery?->delivered_at?->timezone('America/Bogota')->format('d/m g:i a')),
            LogisticsStatus::InTransit => self::step('delivered', 'Entregado', 'current', 'En tránsito'),
            LogisticsStatus::OutForDelivery => self::step('delivered', 'Entregado', 'current', 'En reparto'),
            LogisticsStatus::Dispatched => self::step('delivered', 'Entregado', 'current', 'En camino'),
            LogisticsStatus::Incident => self::step('delivered', 'Entregado', 'blocked', $order->delivery?->issue_note ?: 'Incidencia en la entrega'),
            LogisticsStatus::Returned => self::step('delivered', 'Entregado', 'blocked', 'Devuelto'),
            default => self::step('delivered', 'Entregado', 'todo', null),
        };
    }

    /**
     * El primer paso pendiente (sin «waiting» ni bloqueo) queda «en curso» para que siempre
     * se vea dónde está el pedido.
     *
     * @param  list<Step>  $steps
     * @return list<Step>
     */
    private static function markCurrent(array $steps): array
    {
        foreach ($steps as $step) {
            if (in_array($step['state'], ['current', 'blocked'], true)) {
                return $steps;
            }
        }

        foreach ($steps as $index => $step) {
            if ($step['state'] === 'todo') {
                $steps[$index]['state'] = 'current';

                break;
            }
        }

        return $steps;
    }

    /**
     * Frase principal, siguiente acción sugerida y color.
     *
     * @param  list<Step>  $steps
     * @return array{0: string, 1: ?string, 2: 'success'|'warning'|'danger'|'info'|'gray'}
     */
    private static function summary(Order $order, array $steps): array
    {
        $byKey = array_column($steps, null, 'key');

        if ($order->status === OrderStatus::Completed) {
            return ['Pedido completado', null, 'success'];
        }

        if ($byKey['confirmed']['state'] === 'blocked') {
            return ['El proveedor no tiene todo', 'Habla con el cliente: cambia el producto o cancela esa parte.', 'danger'];
        }

        if ($byKey['delivered']['state'] === 'blocked') {
            return [$order->logistics_status === LogisticsStatus::Returned ? 'Pedido devuelto' : 'Incidencia en la entrega',
                $order->logistics_status === LogisticsStatus::Returned ? 'Revisa la guía de devolución y el reembolso.' : 'Contacta al cliente y reprograma con «Logística».', 'danger'];
        }

        if ($byKey['confirmed']['state'] === 'current') {
            return $order->supplierConfirmations->isNotEmpty()
                ? ['Esperando al proveedor', 'Envíale la consulta con «Preguntar a…» o registra su respuesta.', 'warning']
                : ['Por confirmar', 'Revisa el pedido y confírmalo.', 'warning'];
        }

        if ($byKey['paid']['state'] === 'current' && str_contains((string) $byKey['paid']['detail'], 'verificar')) {
            return ['Pago por verificar', 'Revisa el comprobante en «Pagos» y apruébalo.', 'warning'];
        }

        return match ($order->logistics_status) {
            LogisticsStatus::PendingDispatch => ['Listo para preparar', 'Pásalo a «Preparando» en «Logística».', 'info'],
            LogisticsStatus::Preparing => ['Preparando', 'Registra la guía o asigna un mensajero para despachar.', 'info'],
            LogisticsStatus::Dispatched, LogisticsStatus::InTransit, LogisticsStatus::OutForDelivery => ['En camino al cliente', $order->payment_status === PaymentStatus::Paid ? null : 'Al entregar y quedar pagado se completa solo.', 'info'],
            LogisticsStatus::Delivered => ['Entregado', $order->payment_status === PaymentStatus::Paid ? null : 'Falta el pago: regístralo con «Registrar pago» y se completa solo.', 'warning'],
            default => ['En proceso', null, 'info'],
        };
    }

    /** @return Progress */
    private static function cancelled(Order $order): array
    {
        return [
            'steps' => [
                self::step('received', 'Recibido', 'done', $order->placed_at->timezone('America/Bogota')->format('d/m g:i a')),
                self::step('cancelled', 'Cancelado', 'blocked', $order->cancellation_reason),
            ],
            'done' => 0,
            'total' => 0,
            'percent' => 0,
            'headline' => 'Pedido cancelado',
            'next' => $order->cancellation_reason,
            'tone' => 'gray',
        ];
    }

    /**
     * @param  'done'|'current'|'waiting'|'blocked'|'todo'  $state
     * @return Step
     */
    private static function step(string $key, string $label, string $state, ?string $detail): array
    {
        return ['key' => $key, 'label' => $label, 'state' => $state, 'detail' => $detail];
    }
}
