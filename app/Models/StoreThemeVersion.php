<?php

namespace App\Models;

use App\Enums\StoreTheme;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\StoreThemeVersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Una versión del tema visual de la tienda (ADR-019): un borrador, la publicada o una
 * anterior. Publicar o restaurar nunca borra versiones: así siempre se puede volver atrás.
 *
 * @property int $id
 * @property int $organization_id
 * @property StoreTheme $theme
 * @property string $theme_version
 * @property string $status draft | published | superseded | discarded
 * @property ?array<string, mixed> $settings
 * @property ?string $note
 * @property ?int $restored_from_id
 * @property ?int $created_by
 * @property ?int $published_by
 * @property ?Carbon $published_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read ?User $creator
 * @property-read ?User $publisher
 */
class StoreThemeVersion extends Model
{
    /** @use HasFactory<StoreThemeVersionFactory> */
    use Auditable, BelongsToOrganization, HasFactory;

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const SUPERSEDED = 'superseded';

    public const DISCARDED = 'discarded';

    public const STATUS_LABELS = [
        self::DRAFT => 'Borrador',
        self::PUBLISHED => 'Publicado',
        self::SUPERSEDED => 'Anterior',
        self::DISCARDED => 'Descartado',
    ];

    /** Atributos que registra la auditoría (los cambios los hace el dominio con forceFill). */
    protected $fillable = ['theme', 'status', 'settings', 'note', 'published_at'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => self::DRAFT, 'settings' => null, 'note' => null, 'restored_from_id' => null, 'created_by' => null, 'published_by' => null, 'published_at' => null];

    protected function casts(): array
    {
        return [
            'theme' => StoreTheme::class,
            'settings' => 'array',
            'published_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
