<?php

namespace App\Models;

use App\Enums\SellerApplicationStatus;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\SellerApplicationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Solicitud pública para convertirse en vendedor (ADR-011). Al aprobarla se crea el
 * usuario con rol «seller»; el portal completo de vendedores llega en la Fase 2.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $name
 * @property string $phone
 * @property string $email
 * @property ?string $city
 * @property ?string $document_number
 * @property ?string $sales_channels
 * @property ?string $message
 * @property SellerApplicationStatus $status
 * @property Carbon $data_consent_at
 * @property string $data_consent_version
 * @property ?int $reviewed_by
 * @property ?Carbon $reviewed_at
 * @property ?string $review_note
 * @property ?int $user_id
 * @property-read ?User $user
 * @property-read ?User $reviewer
 */
#[Fillable(['name', 'phone', 'email', 'city', 'document_number', 'sales_channels', 'message'])]
class SellerApplication extends Model
{
    /** @use HasFactory<SellerApplicationFactory> */
    use Auditable, BelongsToOrganization, HasFactory;

    /**
     * Valores por defecto en memoria (iguales a los de la base de datos).
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => 'pending'];

    protected $hidden = ['ip_address'];

    protected function casts(): array
    {
        return [
            'status' => SellerApplicationStatus::class,
            'data_consent_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
