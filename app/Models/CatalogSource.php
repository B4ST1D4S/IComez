<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\CatalogSourceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Catálogo en línea de un proveedor que IComez sincroniza (ADR-010). Solo se sincroniza
 * si el proveedor tiene registrada la autorización (suppliers.catalog_access_authorized_at).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $supplier_id
 * @property string $provider
 * @property string $url
 * @property string $price_field
 * @property bool $import_without_cost Importa productos sin precio con costo pendiente (lo registra el proveedor)
 * @property bool $use_reference_price Ganancia = precio detal del proveedor − costo
 * @property ?int $shipping_per_unit Mensajería a sumar al precio de cada producto
 * @property string $cost_tax_rate
 * @property int $sync_interval_minutes
 * @property bool $is_active
 * @property ?Carbon $last_synced_at
 * @property ?Carbon $last_full_read_at Última lectura de todas las fichas (Treinta)
 * @property ?string $last_status
 * @property ?string $last_message
 * @property ?array<string, int> $last_stats
 * @property-read Supplier $supplier
 */
#[Fillable(['supplier_id', 'provider', 'url', 'price_field', 'import_without_cost', 'cost_tax_rate', 'use_reference_price', 'shipping_per_unit', 'sync_interval_minutes', 'is_active'])]
class CatalogSource extends Model
{
    /** @use HasFactory<CatalogSourceFactory> */
    use Auditable, BelongsToOrganization, HasFactory;

    public const PROVIDER_VERCATALOGO = 'vercatalogo';

    public const PROVIDER_TREINTA = 'treinta';

    /** Plataformas de catálogo que IComez sabe leer. */
    public const PROVIDERS = [
        self::PROVIDER_VERCATALOGO => 'vercatalogo.com',
        self::PROVIDER_TREINTA => 'Treinta (catalogo.treinta.co)',
    ];

    /** Campos de precio de vercatalogo que se pueden usar como costo. */
    public const PRICE_FIELDS = [
        'pcia' => 'Precio principal (pcia) — precio de caja por unidad',
        'psia' => 'Precio secundario (psia) — unidad suelta',
    ];

    /**
     * Valores por defecto en memoria (iguales a los de la base de datos).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['provider' => 'vercatalogo', 'price_field' => 'pcia', 'cost_tax_rate' => '19.00', 'use_reference_price' => false, 'import_without_cost' => false, 'sync_interval_minutes' => 120, 'is_active' => true];

    protected function casts(): array
    {
        return [
            'cost_tax_rate' => 'decimal:2',
            'sync_interval_minutes' => 'integer',
            'use_reference_price' => 'boolean',
            'import_without_cost' => 'boolean',
            'shipping_per_unit' => 'integer',
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
            'last_full_read_at' => 'datetime',
            'last_stats' => 'array',
        ];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return HasMany<CatalogSourceCategory, $this> */
    public function categoryMappings(): HasMany
    {
        return $this->hasMany(CatalogSourceCategory::class)->orderBy('external_name');
    }

    /** @return HasMany<SupplierOffer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(SupplierOffer::class);
    }

    public function isAuthorized(): bool
    {
        return $this->supplier->catalog_access_authorized_at !== null;
    }

    /** Le toca sincronizar según su intervalo. */
    public function isDue(): bool
    {
        return $this->is_active && ($this->last_synced_at === null || $this->last_synced_at->addMinutes($this->sync_interval_minutes)->isPast());
    }
}
