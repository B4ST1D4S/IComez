<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Punto del recorrido del mensajero durante una entrega (ADR-014). Solo se registra
 * mientras la entrega está en ruta y con su autorización; se borra a los días
 * definidos en icomez.delivery_positions_days (minimización, Ley 1581).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $delivery_id
 * @property string $lat
 * @property string $lng
 * @property ?int $accuracy
 * @property Carbon $recorded_at
 * @property-read Delivery $delivery
 */
class DeliveryPosition extends Model
{
    use BelongsToOrganization, Prunable;

    public $timestamps = false;

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime', 'accuracy' => 'integer'];
    }

    /** @return BelongsTo<Delivery, $this> */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->withoutGlobalScopes()->where('recorded_at', '<', now()->subDays((int) config('icomez.delivery_positions_days', 15)));
    }
}
