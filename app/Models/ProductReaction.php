<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\ProductReactionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * «Me gusta» o «Guardado» de un producto (ADR-020). No guarda datos personales: el dueño
 * es la cuenta del cliente o un identificador aleatorio de su dispositivo.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $product_id
 * @property string $kind like | save
 * @property string $owner_key
 * @property ?int $user_id
 * @property Carbon $created_at
 * @property-read Product $product
 */
class ProductReaction extends Model
{
    /** @use HasFactory<ProductReactionFactory> */
    use BelongsToOrganization, HasFactory;

    public const LIKE = 'like';

    public const SAVE = 'save';

    public const KINDS = [self::LIKE, self::SAVE];

    public const UPDATED_AT = null;

    /** @var array<string, mixed> */
    protected $attributes = ['user_id' => null];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
