<?php

namespace App\Domain\Deliveries;

use App\Domain\Orders\OrderRuleException;

/**
 * Punto GPS que llega del celular. Valida rangos y descarta lecturas imprecisas
 * (más de 2 km de margen) para no mover el progreso con datos malos.
 */
final readonly class Coordinates
{
    private const MAX_ACCURACY_METERS = 2_000;

    public function __construct(public float $latitude, public float $longitude, public ?int $accuracy = null)
    {
        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180 || ($latitude === 0.0 && $longitude === 0.0)) {
            throw new OrderRuleException('No pudimos leer la ubicación.');
        }
    }

    /** @param  array<string, mixed>|null  $data */
    public static function tryFrom(?array $data): ?self
    {
        if ($data === null || ! is_numeric($data['lat'] ?? null) || ! is_numeric($data['lng'] ?? null)) {
            return null;
        }

        $accuracy = is_numeric($data['accuracy'] ?? null) ? (int) round((float) $data['accuracy']) : null;

        try {
            return new self((float) $data['lat'], (float) $data['lng'], $accuracy);
        } catch (OrderRuleException) {
            return null;
        }
    }

    public function isPrecise(): bool
    {
        return $this->accuracy === null || $this->accuracy <= self::MAX_ACCURACY_METERS;
    }

    public function lat(): string
    {
        return number_format($this->latitude, 6, '.', '');
    }

    public function lng(): string
    {
        return number_format($this->longitude, 6, '.', '');
    }
}
