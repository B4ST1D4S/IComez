<?php

namespace App\Domain\Deliveries\Actions;

use App\Domain\Deliveries\Coordinates;
use App\Domain\Deliveries\DeliveryLogistics;
use App\Domain\Orders\OrderRuleException;
use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * El mensajero sale con el paquete (ADR-014): queda la hora y, si autorizó compartir su
 * ubicación, el punto exacto de salida. El pedido pasa a «En reparto». También sirve para
 * retomar la ruta después de una novedad.
 */
class StartDelivery
{
    /** Tiempos de ruta que puede elegir el mensajero al salir. */
    public const ROUTE_MINUTES = [15, 30, 45, 60, 90, 120];

    public function __construct(private DeliveryLogistics $logistics) {}

    public function handle(Delivery $delivery, User $courier, int $estimatedMinutes, bool $sharesLocation, ?Coordinates $origin = null): Delivery
    {
        if ($delivery->courier_id !== $courier->id) {
            throw new OrderRuleException('Esta entrega no está asignada a ti.');
        }

        if (! in_array($estimatedMinutes, self::ROUTE_MINUTES, true)) {
            throw new OrderRuleException('Elige cuánto tardas aproximadamente.');
        }

        return DB::transaction(function () use ($delivery, $courier, $estimatedMinutes, $sharesLocation, $origin): Delivery {
            /** @var Delivery $locked */
            $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->canTransitionTo(DeliveryStatus::OnRoute)) {
                throw new OrderRuleException('Esta entrega ya no se puede iniciar.');
            }

            $resuming = $locked->status === DeliveryStatus::Issue && $locked->started_at !== null;
            $locked->status = DeliveryStatus::OnRoute;
            $locked->estimated_minutes = $estimatedMinutes;
            $locked->issue_note = null;

            if (! $resuming) {
                $locked->started_at = now();
                $locked->progress = 0;
            }

            $locked->location_consent_at = $sharesLocation ? now() : null;

            if ($sharesLocation && $origin !== null && $origin->isPrecise()) {
                if (! $locked->hasOrigin()) {
                    $locked->origin_lat = $origin->lat();
                    $locked->origin_lng = $origin->lng();
                }

                $locked->last_lat = $origin->lat();
                $locked->last_lng = $origin->lng();
                $locked->last_accuracy = $origin->accuracy;
                $locked->last_located_at = now();
            }

            $locked->save();

            $this->logistics->outForDelivery($locked->order, $courier, ($resuming ? 'El mensajero retomó la ruta' : 'El mensajero salió a entregar').' (≈ '.$estimatedMinutes.' min)');

            return $locked;
        });
    }
}
