<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Visita a una página de la tienda (ADR-017). Una por visitante, página y día. No guarda
 * IP, sesión ni datos personales: solo una huella diaria que no permite identificar a nadie.
 *
 * @property int $id
 * @property int $organization_id
 * @property Carbon $visited_on
 * @property string $visitor_hash
 * @property string $page_type
 * @property string $path
 * @property ?int $product_id
 * @property ?int $seller_id
 * @property ?string $source
 * @property bool $is_mobile
 * @property Carbon $created_at
 */
class StoreVisit extends Model
{
    use BelongsToOrganization, Prunable;

    public const UPDATED_AT = null;

    /** Días que se guardan las visitas (dos años, para comparar temporadas). */
    public const KEEP_DAYS = 730;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['visited_on' => 'date', 'is_mobile' => 'boolean', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->withoutGlobalScopes()->where('visited_on', '<', now()->subDays(self::KEEP_DAYS)->toDateString());
    }
}
