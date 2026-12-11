<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\SupplierPriceLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Enlace secreto para que el proveedor registre en IComez sus costos, precio sugerido,
 * disponibilidad y cantidad, sin cuenta (ADR-010). Vence y se puede generar otro.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $supplier_id
 * @property string $token
 * @property ?list<int> $offer_ids Productos (ofertas) elegidos para este enlace; null = todos los del proveedor
 * @property Carbon $expires_at
 * @property ?int $created_by
 * @property ?Carbon $last_used_at
 * @property int $saved_count
 * @property-read Supplier $supplier
 * @property-read Organization $organization
 */
#[Fillable(['supplier_id', 'offer_ids', 'expires_at', 'created_by'])]
class SupplierPriceLink extends Model
{
    use BelongsToOrganization;

    /** @use HasFactory<SupplierPriceLinkFactory> */
    use HasFactory;

    /** Días que dura un enlace nuevo. */
    public const DAYS = 7;

    protected $hidden = ['token'];

    protected static function booted(): void
    {
        static::creating(function (SupplierPriceLink $link): void {
            $link->token ??= Str::random(64);
            $link->expires_at ??= now()->addDays(self::DAYS);
        });
    }

    protected function casts(): array
    {
        return [
            'offer_ids' => 'array',
            'expires_at' => 'datetime',
            'last_used_at' => 'datetime',
            'saved_count' => 'integer',
        ];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function publicUrl(): string
    {
        return route('supplier.prices', $this->token);
    }
}
