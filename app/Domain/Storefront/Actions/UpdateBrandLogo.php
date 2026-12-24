<?php

namespace App\Domain\Storefront\Actions;

use App\Domain\Storefront\StorefrontRuleException;
use App\Models\Organization;
use App\Models\User;
use App\Support\MediaStorage;
use Illuminate\Support\Facades\Storage;

/**
 * Cambia el ícono de la marca (D-69), p. ej. el logo con gorro de Navidad, o vuelve al
 * original con null. Requiere themes.customize. El archivo anterior se borra para no acumular.
 */
class UpdateBrandLogo
{
    public function handle(Organization $organization, ?string $path, User $by): Organization
    {
        if (! $by->can('themes.customize')) {
            throw new StorefrontRuleException('No tienes permiso para cambiar el logo.');
        }

        $previous = $organization->logo_path;

        $organization->forceFill(['logo_path' => filled($path) ? $path : null])->save();

        if (filled($previous) && $previous !== $organization->logo_path) {
            Storage::disk(MediaStorage::DISK)->delete($previous);
        }

        activity()->performedOn($organization)->causedBy($by)
            ->event($organization->logo_path === null ? 'logo_restored' : 'logo_updated')
            ->log($organization->logo_path === null ? 'Volvió al logo original' : 'Cambió el logo');

        return $organization;
    }
}
