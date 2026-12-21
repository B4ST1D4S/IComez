<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasVisibleCode;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * Cliente (código CLI-000001). En la tienda v1 se identifica por su celular, sin cuenta.
 *
 * @property int $id
 * @property int $organization_id
 * @property string $code
 * @property string $name
 * @property string $phone
 * @property ?string $email
 * @property ?string $document_number
 * @property ?Carbon $data_consent_at
 * @property ?string $data_consent_version
 * @property ?Carbon $marketing_consent_at
 * @property-read ?User $user
 */
#[Fillable(['name', 'phone', 'email', 'document_number', 'data_consent_at', 'data_consent_version', 'marketing_consent_at', 'notes'])]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use Auditable, BelongsToOrganization, HasFactory, HasVisibleCode;

    public static function codePrefix(): string
    {
        return 'CLI';
    }

    public static function codeDigits(): int
    {
        return 6;
    }

    protected function casts(): array
    {
        return [
            'data_consent_at' => 'datetime',
            'marketing_consent_at' => 'datetime',
        ];
    }

    /** @return HasOne<User, $this> */
    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    /**
     * Bonos de descuento (D-55).
     *
     * @return HasMany<CustomerBonus, $this>
     */
    public function bonuses(): HasMany
    {
        return $this->hasMany(CustomerBonus::class)->latest('id');
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class)->latest('placed_at');
    }
}
