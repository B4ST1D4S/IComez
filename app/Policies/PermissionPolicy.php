<?php

namespace App\Policies;

use App\Models\User;

/**
 * Política base: traduce cada habilidad a un permiso "módulo.acción" de App\Support\Permissions.
 * Las subclases definen el módulo y, si hace falta, ajustan habilidades concretas.
 * La eliminación definitiva está bloqueada por defecto para conservar el historial.
 */
abstract class PermissionPolicy
{
    abstract protected function module(): string;

    protected function viewPermission(): string
    {
        return $this->module().'.view';
    }

    protected function writePermission(string $action): string
    {
        return $this->module().'.'.$action;
    }

    public function viewAny(User $user): bool
    {
        return $user->can($this->viewPermission());
    }

    public function view(User $user, mixed $record = null): bool
    {
        return $user->can($this->viewPermission());
    }

    public function create(User $user): bool
    {
        return $user->can($this->writePermission('create'));
    }

    public function update(User $user, mixed $record = null): bool
    {
        return $user->can($this->writePermission('update'));
    }

    public function delete(User $user, mixed $record = null): bool
    {
        return $user->can($this->writePermission('delete'));
    }

    public function deleteAny(User $user): bool
    {
        return $user->can($this->writePermission('delete'));
    }

    public function restore(User $user, mixed $record = null): bool
    {
        return $user->can($this->writePermission('delete'));
    }

    public function restoreAny(User $user): bool
    {
        return $user->can($this->writePermission('delete'));
    }

    public function forceDelete(User $user, mixed $record = null): bool
    {
        return false;
    }

    public function forceDeleteAny(User $user): bool
    {
        return false;
    }

    public function reorder(User $user): bool
    {
        return $user->can($this->writePermission('update'));
    }
}
