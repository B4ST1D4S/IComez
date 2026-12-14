<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\StoreEntryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una visita (entrada) a la tienda (ADR-017). Si la persona entra 3 veces en el día son 3
 * visitas; una entrada termina tras 30 minutos sin actividad. Sin datos personales.
 *
 * @property int $id
 * @property int $organization_id
 * @property Carbon $visited_on
 * @property string $visitor_hash
 * @property string $landing_path
 * @property int $pages
 * @property ?int $seller_id
 * @property ?string $source
 * @property bool $is_mobile
 * @property Carbon $started_at
 * @property Carbon $last_seen_at
 */
class StoreEntry extends Model
{
    /** @use HasFactory<StoreEntryFactory> */
    use BelongsToOrganization, HasFactory, Prunable;

    public $timestamps = false;

    /** Minutos sin actividad tras los cuales la siguiente página cuenta como otra visita. */
    public const IDLE_MINUTES = 30;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'visited_on' => 'date',
            'pages' => 'integer',
            'is_mobile' => 'boolean',
            'started_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->withoutGlobalScopes()->where('visited_on', '<', now()->subDays(StoreVisit::KEEP_DAYS)->toDateString());
    }
}
