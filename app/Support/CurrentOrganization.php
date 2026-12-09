<?php

namespace App\Support;

use App\Models\Organization;
use Illuminate\Support\Facades\Auth;

/**
 * Resuelve la organización activa de la petición (ADR-001).
 *
 * Orden: organización fijada explícitamente → la del usuario autenticado → la
 * organización de la tienda pública (config icomez.storefront_organization).
 */
class CurrentOrganization
{
    private ?Organization $organization = null;

    private bool $resolved = false;

    public function set(?Organization $organization): void
    {
        $this->organization = $organization;
        $this->resolved = true;
    }

    public function get(): ?Organization
    {
        if (! $this->resolved) {
            $this->organization = $this->resolve();
            $this->resolved = $this->organization !== null;
        }

        return $this->organization;
    }

    public function id(): ?int
    {
        return $this->get()?->id;
    }

    /** Organización activa o error si no hay ninguna (para escrituras). */
    public function getOrFail(): Organization
    {
        return $this->get() ?? throw new \RuntimeException('No hay una organización activa para esta operación.');
    }

    public function forget(): void
    {
        $this->organization = null;
        $this->resolved = false;
    }

    private function resolve(): ?Organization
    {
        $user = Auth::user();

        if ($user?->organization_id !== null) {
            return Organization::query()->find($user->organization_id);
        }

        $slug = config('icomez.storefront_organization');

        return $slug ? Organization::query()->where('slug', $slug)->first() : null;
    }
}
