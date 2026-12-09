<?php

namespace App\Models\Concerns;

use App\Domain\Codes\CodeGenerator;
use Illuminate\Database\Eloquent\Model;

/**
 * Asigna el código visible al crear el registro. El modelo define:
 *  - codePrefix(): string        ej. "PROV"
 *  - codeDigits(): int           ej. 5
 *  - codeIsYearly(): bool        (opcional) incluye el año, ej. PED-2026-000123
 *
 * Debe usarse junto con BelongsToOrganization (el creating de ese trait corre antes).
 *
 * @mixin Model
 */
trait HasVisibleCode
{
    public static function bootHasVisibleCode(): void
    {
        static::creating(function (self $model): void {
            if (empty($model->code)) {
                $model->code = app(CodeGenerator::class)->next(
                    (int) $model->organization_id,
                    static::codePrefix(),
                    static::codeDigits(),
                    static::codeIsYearly(),
                );
            }
        });
    }

    public static function codeIsYearly(): bool
    {
        return false;
    }
}
