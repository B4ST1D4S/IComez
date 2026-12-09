<?php

namespace App\Domain\Orders\Actions;

use App\Domain\Orders\OrderHistory;
use App\Domain\Orders\OrderRuleException;
use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Registra la guía de un envío por transportadora o de una devolución (ADR-018). La guía
 * (foto o PDF) es obligatoria y queda guardada para la trazabilidad de la venta.
 * Al registrar la guía de envío, el pedido pasa solo a «Despachado».
 */
class RegisterShipment
{
    public function __construct(private ChangeLogisticsStatus $logistics) {}

    /** @param string $guidePath Archivo ya guardado en Shipment::GUIDE_DISK (privado). */
    public function handle(Order $order, string $carrier, string $trackingNumber, string $guidePath, User $user, string $kind = 'outbound', ?string $notes = null): Shipment
    {
        if (! $user->can('orders.logistics')) {
            throw new OrderRuleException('No tienes permiso para registrar guías.');
        }

        $carrier = trim($carrier);
        $trackingNumber = strtoupper(preg_replace('/\s+/', '', $trackingNumber) ?? '');

        if ($carrier === '' || mb_strlen($carrier) > 60) {
            throw new OrderRuleException('Indica la transportadora.');
        }

        if (preg_match('/^[A-Z0-9\-]{4,40}$/', $trackingNumber) !== 1) {
            throw new OrderRuleException('El número de guía debe tener entre 4 y 40 letras o números.');
        }

        if (! in_array($kind, ['outbound', 'return'], true)) {
            throw new OrderRuleException('Tipo de guía no válido.');
        }

        if ($guidePath === '' || ! Storage::disk(Shipment::GUIDE_DISK)->exists($guidePath)) {
            throw new OrderRuleException('Adjunta la foto o el PDF de la guía.');
        }

        return DB::transaction(function () use ($order, $carrier, $trackingNumber, $guidePath, $user, $kind, $notes): Shipment {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($kind === 'outbound' && ! in_array($locked->status, [OrderStatus::Confirmed, OrderStatus::InProgress], true)) {
                throw new OrderRuleException('Solo se despachan pedidos confirmados.');
            }

            $shipment = new Shipment;
            $shipment->forceFill([
                'organization_id' => $locked->organization_id,
                'order_id' => $locked->id,
                'kind' => $kind,
                'carrier' => $carrier,
                'tracking_number' => $trackingNumber,
                'guide_path' => $guidePath,
                'shipped_at' => now(),
                'registered_by' => $user->id,
                'notes' => filled($notes) ? mb_substr(trim((string) $notes), 0, 250) : null,
            ])->save();

            $label = $kind === 'return' ? 'Guía de devolución' : 'Guía de envío';
            OrderHistory::record($locked, 'logistics', $locked->logistics_status->value, $locked->logistics_status->value, $user, "{$label}: {$carrier} {$trackingNumber}");

            // Con la guía de envío, el pedido queda despachado sin pasos extra.
            if ($kind === 'outbound') {
                foreach ([LogisticsStatus::Preparing, LogisticsStatus::Dispatched] as $next) {
                    if ($locked->refresh()->logistics_status->canTransitionTo($next)) {
                        $this->logistics->handle($locked, $next, $user, "Guía {$carrier} {$trackingNumber}");
                    }
                }
            }

            $order->refresh();

            return $shipment;
        });
    }
}
