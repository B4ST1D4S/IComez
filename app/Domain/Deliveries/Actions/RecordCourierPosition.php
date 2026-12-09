<?php

namespace App\Domain\Deliveries\Actions;

use App\Domain\Deliveries\Coordinates;
use App\Domain\Deliveries\RouteProgress;
use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use App\Models\DeliveryPosition;
use App\Models\User;

/**
 * Guarda la posición del mensajero mientras está en ruta y con su autorización
 * (ADR-014). Ignora lecturas muy seguidas o imprecisas. Devuelve el progreso actual.
 */
class RecordCourierPosition
{
    private const MIN_SECONDS_BETWEEN = 10;

    public function handle(Delivery $delivery, User $courier, Coordinates $point): int
    {
        $delivery->refresh();

        if ($delivery->courier_id !== $courier->id || $delivery->status !== DeliveryStatus::OnRoute || $delivery->location_consent_at === null || ! $point->isPrecise()) {
            return $delivery->currentProgress();
        }

        if ($delivery->last_located_at !== null && $delivery->last_located_at->diffInSeconds(now()) < self::MIN_SECONDS_BETWEEN) {
            return $delivery->currentProgress();
        }

        if (! $delivery->hasOrigin()) {
            $delivery->origin_lat = $point->lat();
            $delivery->origin_lng = $point->lng();
        }

        $delivery->last_lat = $point->lat();
        $delivery->last_lng = $point->lng();
        $delivery->last_accuracy = $point->accuracy;
        $delivery->last_located_at = now();
        $delivery->progress = max($delivery->progress, RouteProgress::estimate($delivery));
        $delivery->save();

        $position = new DeliveryPosition;
        $position->organization_id = $delivery->organization_id;
        $position->delivery_id = $delivery->id;
        $position->lat = $point->lat();
        $position->lng = $point->lng();
        $position->accuracy = $point->accuracy;
        $position->recorded_at = now();
        $position->save();

        return $delivery->progress;
    }
}
