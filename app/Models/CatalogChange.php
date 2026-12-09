<?php

namespace App\Models;

use App\Enums\CatalogChangeType;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\CatalogChangeFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Novedad de un producto detectada al sincronizar (ADR-016): nuevo, cambio de costo,
 * agotado o de vuelta. Solo inserción; se marca como revisada. Los costos son
 * confidenciales (permiso offers.view_costs).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $catalog_source_id
 * @property ?int $catalog_sync_run_id
 * @property ?int $supplier_offer_id
 * @property ?int $product_id
 * @property CatalogChangeType $type
 * @property string $external_id
 * @property string $external_name
 * @property ?string $external_category
 * @property ?int $old_cost
 * @property ?int $new_cost
 * @property ?Carbon $reviewed_at
 * @property ?int $reviewed_by
 * @property Carbon $created_at
 * @property-read CatalogSource $source
 * @property-read ?Product $product
 * @property-read ?SupplierOffer $offer
 * @property-read ?CatalogSyncRun $run
 */
class CatalogChange extends Model
{
    /** @use HasFactory<CatalogChangeFactory> */
    use BelongsToOrganization, HasFactory, Prunable;

    public const UPDATED_AT = null;

    /** Días que se guardan las novedades. */
    public const KEEP_DAYS = 180;

    protected $guarded = ['id'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'reviewed_at' => null, 'reviewed_by' => null, 'old_cost' => null, 'new_cost' => null,
        'product_id' => null, 'supplier_offer_id' => null, 'catalog_sync_run_id' => null, 'external_category' => null,
    ];

    protected function casts(): array
    {
        return [
            'type' => CatalogChangeType::class,
            'old_cost' => 'integer',
            'new_cost' => 'integer',
            'reviewed_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<CatalogSource, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(CatalogSource::class, 'catalog_source_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<SupplierOffer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(SupplierOffer::class, 'supplier_offer_id');
    }

    /** @return BelongsTo<CatalogSyncRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(CatalogSyncRun::class, 'catalog_sync_run_id');
    }

    /** Variación del costo en porcentaje con un decimal y signo, o null si no aplica. */
    public function costChangePercent(): ?string
    {
        if ($this->old_cost === null || $this->new_cost === null || $this->old_cost === 0) {
            return null;
        }

        return bcdiv(bcmul((string) ($this->new_cost - $this->old_cost), '100', 4), (string) $this->old_cost, 1);
    }

    /** @param Builder<static> $query */
    public function scopeUnreviewed(Builder $query): void
    {
        $query->whereNull('reviewed_at');
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->withoutGlobalScopes()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
