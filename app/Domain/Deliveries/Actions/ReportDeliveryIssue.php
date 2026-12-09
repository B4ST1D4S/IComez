<?php

namespace App\Domain\Deliveries\Actions;

use App\Domain\Deliveries\DeliveryLogistics;
use App\Domain\Orders\OrderRuleException;
use App\Enums\DeliveryStatus;
use App\Enums\LogisticsStatus;
use App\Models\Delivery;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * El mensajero reporta una novedad (cliente ausente, dirección errada…). El pedido
 * queda en «Incidencia» con la nota y se deja de compartir la ubicación hasta retomar.
 */
class ReportDeliveryIssue
{
    public function __construct(private DeliveryLogistics $logistics) {}

    public function handle(Delivery $delivery, User $courier, string $note): Delivery
    {
        $note = trim($note);

        if ($delivery->courier_id !== $courier->id) {
            throw new OrderRuleException('Esta entrega no está asignada a ti.');
        }

        if (mb_strlen($note) < 5) {
            throw new OrderRuleException('Cuéntanos qué pasó.');
        }

        return DB::transaction(function () use ($delivery, $courier, $note): Delivery {
            /** @var Delivery $locked */
            $locked = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->canTransitionTo(DeliveryStatus::Issue)) {
                throw new OrderRuleException('Solo se reporta una novedad durante la ruta.');
            }

            $locked->status = DeliveryStatus::Issue;
            $locked->issue_note = mb_substr($note, 0, 255);
            $locked->save();

            $this->logistics->to($locked->order, LogisticsStatus::Incident, $courier, 'Novedad del mensajero: '.$locked->issue_note);

            return $locked;
        });
    }
}
