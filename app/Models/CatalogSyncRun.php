<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Una sincronización de un catálogo de proveedor (ADR-016).
 *
 * @property int $id
 * @property int $organization_id
 * @property int $catalog_source_id
 * @property ?int $user_id
 * @property string $status
 * @property ?array<string, int> $stats
 * @property ?string $message
 * @property Carbon $started_at
 * @property ?Carbon $finished_at
 * @property-read CatalogSource $source
 * @property-read ?User $user
 */
class CatalogSyncRun extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected $guarded = ['id'];

    /** @var array<string, mixed> */
    protected $attributes = ['user_id' => null, 'stats' => null, 'message' => null, 'finished_at' => null];

    protected function casts(): array
    {
        return ['stats' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    /** @return BelongsTo<CatalogSource, $this> */
    public function source(): BelongsTo
    {
        return $this->belongsTo(CatalogSource::class, 'catalog_source_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<CatalogChange, $this> */
    public function changes(): HasMany
    {
        return $this->hasMany(CatalogChange::class);
    }
}
