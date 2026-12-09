<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\ShippingZoneFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Zona de entrega con su tarifa (D-17: Cali y alrededores, tarifas parametrizables).
 * Solo las zonas activas aparecen en el checkout.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property int $fee
 * @property ?int $free_shipping_from
 * @property ?string $delivery_estimate
 * @property bool $allows_cash_on_delivery
 * @property bool $is_active
 * @property int $sort_order
 */
#[Fillable(['name', 'fee', 'free_shipping_from', 'delivery_estimate', 'allows_cash_on_delivery', 'is_active', 'sort_order'])]
class ShippingZone extends Model
{
    /** @use HasFactory<ShippingZoneFactory> */
    use Auditable, BelongsToOrganization, HasFactory;

    /**
     * Valores por defecto en memoria (iguales a los de la base de datos).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['fee' => 0, 'allows_cash_on_delivery' => true, 'is_active' => false, 'sort_order' => 0];

    protected function casts(): array
    {
        return [
            'fee' => 'integer',
            'free_shipping_from' => 'integer',
            'allows_cash_on_delivery' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /** @param Builder<ShippingZone> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** Costo de envío para un subtotal dado (gratis desde el umbral configurado). */
    public function feeFor(int $subtotal): int
    {
        if ($this->free_shipping_from !== null && $subtotal >= $this->free_shipping_from) {
            return 0;
        }

        return $this->fee;
    }
}
