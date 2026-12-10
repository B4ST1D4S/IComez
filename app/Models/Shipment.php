<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use App\Support\MediaStorage;
use Database\Factories\ShipmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Guía de un envío por transportadora o de una devolución (ADR-018). La foto o el PDF de
 * la guía se guarda en disco privado para la trazabilidad de la venta.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $order_id
 * @property string $kind outbound | return
 * @property string $carrier
 * @property string $tracking_number
 * @property string $guide_path
 * @property Carbon $shipped_at
 * @property ?int $registered_by
 * @property ?string $notes
 * @property-read Order $order
 * @property-read ?User $registrar
 */
class Shipment extends Model
{
    /** @use HasFactory<ShipmentFactory> */
    use Auditable, BelongsToOrganization, HasFactory;

    public const GUIDE_DISK = MediaStorage::PRIVATE_DISK;

    /**
     * Transportadoras frecuentes y su página de rastreo ({guia} se reemplaza por el número).
     *
     * @var array<string, ?string>
     */
    public const CARRIERS = [
        'Servientrega' => 'https://www.servientrega.com/wps/portal/rastreo-envio?guia={guia}',
        'Interrapidísimo' => 'https://www.interrapidisimo.com/sigue-tu-envio/?guia={guia}',
        'Coordinadora' => 'https://coordinadora.com/rastreo/rastreo-de-guia/detalle-de-rastreo-de-guia/?guia={guia}',
        'Envía' => 'https://envia.co/rastreo/?guia={guia}',
        'TCC' => 'https://tcc.com.co/courier/mensajeria/rastrear-envio/?guia={guia}',
        'Deprisa' => 'https://www.deprisa.com/rastreo?guia={guia}',
        'Otra' => null,
    ];

    protected $fillable = ['kind', 'carrier', 'tracking_number', 'notes'];

    /** @var array<string, mixed> */
    protected $attributes = ['kind' => 'outbound', 'notes' => null, 'registered_by' => null];

    protected function casts(): array
    {
        return ['shipped_at' => 'datetime'];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function registrar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by');
    }

    public function isReturn(): bool
    {
        return $this->kind === 'return';
    }

    /** Enlace de rastreo de la transportadora, si se conoce. */
    public function trackingUrl(): ?string
    {
        $template = self::CARRIERS[$this->carrier] ?? null;

        return $template === null ? null : str_replace('{guia}', rawurlencode($this->tracking_number), $template);
    }
}
