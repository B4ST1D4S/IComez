<?php

namespace App\Models;

use App\Domain\Codes\SupplierShortCode;
use App\Enums\PaymentMethod;
use App\Enums\PaymentTerms;
use App\Enums\SupplierStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasVisibleCode;
use App\Support\CurrentOrganization;
use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Proveedor (sección 7). Código visible PROV-00001.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $code
 * @property ?string $short_code Abreviatura visible (VTC_01)
 * @property string $name
 * @property SupplierStatus $status
 * @property ?PaymentTerms $payment_terms
 * @property ?array<int, string> $delivery_modes
 * @property ?Carbon $catalog_access_authorized_at
 * @property string $stock_confirmation_mode catalog | ask | api (ADR-018)
 * @property string $stock_question_channel link | whatsapp | none (ADR-018)
 * @property ?int $priority Desempate a igual costo entre proveedores del mismo producto (1 = primero)
 * @property ?list<string> $dispatch_payment_methods Métodos de pago en que despacha él mismo (D-36)
 * @property ?int $dispatch_fee Domicilio que cobra por entrega
 * @property ?string $dispatch_token Enlace secreto de su mini módulo de guías
 */
#[Fillable([
    'stock_confirmation_mode', 'stock_question_channel', 'short_code', 'priority', 'dispatch_payment_methods', 'dispatch_fee',
    'name', 'legal_name', 'tax_id', 'supplier_type', 'status', 'city', 'address', 'catalog_url',
    'catalog_access_authorized_at', 'payment_terms', 'credit_days', 'delivery_modes',
    'preparation_days', 'dispatch_days', 'warranty_policy', 'return_policy', 'notes',
])]
class Supplier extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use Auditable, BelongsToOrganization, HasFactory, HasVisibleCode, SoftDeletes;

    public static function codePrefix(): string
    {
        return 'PROV';
    }

    public static function codeDigits(): int
    {
        return 5;
    }

    /** La abreviatura visible (VTC_01) se genera sola si queda vacía, al crear o al editar. */
    protected static function booted(): void
    {
        static::saving(function (self $supplier): void {
            if (blank($supplier->short_code)) {
                // Al crear, «saving» corre antes de que BelongsToOrganization asigne la organización.
                $organizationId = (int) ($supplier->organization_id ?: app(CurrentOrganization::class)->id());
                $supplier->short_code = SupplierShortCode::next($organizationId, $supplier->name, $supplier->id);
            }
        });
    }

    /**
     * Valores por defecto en memoria (iguales a los de la base de datos).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['stock_confirmation_mode' => 'ask', 'stock_question_channel' => 'link', 'status' => 'active'];

    protected function casts(): array
    {
        return [
            'status' => SupplierStatus::class,
            'payment_terms' => PaymentTerms::class,
            'delivery_modes' => 'array',
            'catalog_access_authorized_at' => 'datetime',
            'priority' => 'integer',
            'dispatch_payment_methods' => 'array',
            'dispatch_fee' => 'integer',
        ];
    }

    /** ¿Despacha él mismo los pedidos con este método de pago? (D-36). */
    public function dispatchesFor(PaymentMethod $method): bool
    {
        return in_array($method->value, $this->dispatch_payment_methods ?? [], true);
    }

    /**
     * Domicilio que cobra en la zona del cliente: su tarifa de esa zona; si no tiene,
     * el domicilio general; si tampoco, 0 (D-38).
     *
     * @return array{fee: int, source: 'zone'|'general'}
     */
    public function dispatchFeeFor(?int $shippingZoneId): array
    {
        $zoneFee = $shippingZoneId === null ? null
            : $this->zoneFees()->where('shipping_zone_id', $shippingZoneId)->value('fee');

        return $zoneFee !== null
            ? ['fee' => (int) $zoneFee, 'source' => 'zone']
            : ['fee' => (int) ($this->dispatch_fee ?? 0), 'source' => 'general'];
    }

    /** @return HasMany<SupplierZoneFee, $this> */
    public function zoneFees(): HasMany
    {
        return $this->hasMany(SupplierZoneFee::class);
    }

    /** @return HasMany<SupplierDispatch, $this> */
    public function dispatches(): HasMany
    {
        return $this->hasMany(SupplierDispatch::class);
    }

    /** @return HasMany<SupplierContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(SupplierContact::class);
    }

    /** @return HasOne<SupplierContact, $this> */
    public function primaryContact(): HasOne
    {
        return $this->hasOne(SupplierContact::class)->where('is_primary', true);
    }

    /** @return HasMany<SupplierOffer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(SupplierOffer::class);
    }
}
