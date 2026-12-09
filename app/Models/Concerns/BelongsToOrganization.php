<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use App\Support\CurrentOrganization;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aísla los registros por organización (ADR-001): filtra las consultas por la
 * organización activa y la asigna automáticamente al crear.
 *
 * @mixin Model
 */
trait BelongsToOrganization
{
    public static function bootBelongsToOrganization(): void
    {
        static::addGlobalScope('organization', function (Builder $query): void {
            $organizationId = app(CurrentOrganization::class)->id();

            if ($organizationId !== null) {
                $query->where($query->getModel()->qualifyColumn('organization_id'), $organizationId);
            }
        });

        static::creating(function (self $model): void {
            if (empty($model->organization_id)) {
                $model->organization_id = app(CurrentOrganization::class)->getOrFail()->id;
            }
        });
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
