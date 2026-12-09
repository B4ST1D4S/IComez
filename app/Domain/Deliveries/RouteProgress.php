<?php

namespace App\Domain\Deliveries;

use App\Enums\DeliveryStatus;
use App\Models\Delivery;
use Illuminate\Support\Carbon;

/**
 * Porcentaje del recorrido de una entrega (ADR-014):
 * - Si el cliente compartió su ubicación: distancia recorrida desde el punto de salida
 *   frente a la distancia total (en línea recta, sin servicios de mapas).
 * - Si no: tiempo transcurrido frente al tiempo de ruta que estimó el mensajero.
 * Nunca retrocede, no llega a 100 hasta entregar y se queda en 95 si ya «debería» llegar.
 * Las coordenadas son geometría, no dinero: aquí sí se usa float.
 */
final class RouteProgress
{
    private const MIN_ON_ROUTE = 5;

    private const MAX_ON_ROUTE = 95;

    public static function for(Delivery $delivery): int
    {
        return match ($delivery->status) {
            DeliveryStatus::Assigned => 0,
            DeliveryStatus::Delivered => 100,
            DeliveryStatus::OnRoute, DeliveryStatus::Issue => max($delivery->progress, self::estimate($delivery)),
        };
    }

    /** Estimación con la información disponible (sin el mínimo histórico guardado). */
    public static function estimate(Delivery $delivery, ?Carbon $at = null): int
    {
        $byDistance = self::byDistance($delivery);
        $value = $byDistance ?? self::byTime($delivery, $at ?? now());

        return $value === null ? self::MIN_ON_ROUTE : (int) max(self::MIN_ON_ROUTE, min(self::MAX_ON_ROUTE, round($value)));
    }

    public static function estimatedArrival(Delivery $delivery): ?Carbon
    {
        if ($delivery->started_at === null || $delivery->estimated_minutes === null) {
            return null;
        }

        return $delivery->started_at->copy()->addMinutes($delivery->estimated_minutes);
    }

    /** Distancia en metros entre dos puntos (fórmula de haversine). */
    public static function meters(float $fromLat, float $fromLng, float $toLat, float $toLng): float
    {
        $earth = 6_371_000;
        $dLat = deg2rad($toLat - $fromLat);
        $dLng = deg2rad($toLng - $fromLng);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($fromLat)) * cos(deg2rad($toLat)) * sin($dLng / 2) ** 2;

        return 2 * $earth * asin(min(1, sqrt($a)));
    }

    private static function byDistance(Delivery $delivery): ?float
    {
        if (! $delivery->hasOrigin() || ! $delivery->hasDestination() || $delivery->last_lat === null || $delivery->last_lng === null) {
            return null;
        }

        $total = self::meters((float) $delivery->origin_lat, (float) $delivery->origin_lng, (float) $delivery->destination_lat, (float) $delivery->destination_lng);

        // Muy cerca del destino al salir (menos de 150 m): la distancia no dice nada útil.
        if ($total < 150) {
            return null;
        }

        $remaining = self::meters((float) $delivery->last_lat, (float) $delivery->last_lng, (float) $delivery->destination_lat, (float) $delivery->destination_lng);

        return (1 - $remaining / $total) * 100;
    }

    private static function byTime(Delivery $delivery, Carbon $at): ?float
    {
        if ($delivery->started_at === null || ! $delivery->estimated_minutes) {
            return null;
        }

        return $delivery->started_at->diffInSeconds($at) / ($delivery->estimated_minutes * 60) * 100;
    }
}
