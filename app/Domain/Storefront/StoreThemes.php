<?php

namespace App\Domain\Storefront;

use App\Enums\StoreTheme;
use App\Models\Organization;
use App\Models\StoreThemeVersion;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Temas visuales de la tienda (ADR-019): borrador, vista previa, publicación, historial y
 * restauración. Solo cambia `organizations.store_theme` y el historial; nunca toca
 * productos, precios, pedidos ni nada de la lógica comercial.
 *
 * Cada acción valida su permiso aquí (themes.*), no solo ocultando botones.
 */
class StoreThemes
{
    /** Clave de sesión de la vista previa: solo la ve quien la abrió. */
    public const PREVIEW_SESSION_KEY = 'store_theme_preview';

    public function published(Organization $organization): StoreTheme
    {
        return $organization->store_theme;
    }

    public function draft(Organization $organization): ?StoreThemeVersion
    {
        return StoreThemeVersion::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('status', StoreThemeVersion::DRAFT)
            ->latest('id')
            ->first();
    }

    /**
     * Versiones más recientes primero (para el historial).
     *
     * @return Collection<int, StoreThemeVersion>
     */
    public function history(Organization $organization, int $limit = 30): Collection
    {
        return StoreThemeVersion::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->with(['creator', 'publisher'])
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /** Última versión de cada tema (para la fecha y el usuario de su tarjeta). */
    public function lastChangeOf(Organization $organization, StoreTheme $theme): ?StoreThemeVersion
    {
        return StoreThemeVersion::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('theme', $theme->value)
            ->with(['creator', 'publisher'])
            ->latest('updated_at')
            ->first();
    }

    /** Elige un tema como borrador (reemplaza el borrador anterior). La tienda no cambia. */
    public function saveDraft(Organization $organization, StoreTheme $theme, User $user, ?string $note = null): StoreThemeVersion
    {
        $this->authorize($user, 'themes.select', 'elegir temas');

        return DB::transaction(function () use ($organization, $theme, $user, $note): StoreThemeVersion {
            $this->discardDrafts($organization);

            $draft = new StoreThemeVersion;
            $draft->forceFill([
                'organization_id' => $organization->id,
                'theme' => $theme,
                'theme_version' => StoreTheme::VERSION,
                'status' => StoreThemeVersion::DRAFT,
                'note' => $note !== null ? mb_substr(trim($note), 0, 250) : null,
                'created_by' => $user->id,
            ])->save();

            return $draft;
        });
    }

    public function discardDraft(Organization $organization, User $user): void
    {
        $this->authorize($user, 'themes.select', 'descartar borradores');
        $this->discardDrafts($organization);
    }

    /** Publica el borrador: la tienda cambia de tema para todos los clientes. */
    public function publishDraft(Organization $organization, User $user): StoreThemeVersion
    {
        $this->authorize($user, 'themes.publish', 'publicar temas');

        $draft = $this->draft($organization);

        if ($draft === null) {
            throw new StorefrontRuleException('No hay un borrador para publicar. Elige un tema primero.');
        }

        return $this->publish($organization, $draft, $user);
    }

    /** Elige y publica en un paso (quien tiene permiso de publicar). */
    public function publishTheme(Organization $organization, StoreTheme $theme, User $user, ?string $note = null): StoreThemeVersion
    {
        $this->authorize($user, 'themes.publish', 'publicar temas');

        return DB::transaction(function () use ($organization, $theme, $user, $note): StoreThemeVersion {
            $this->discardDrafts($organization);
            $version = $this->newVersion($organization, $theme, $user, $note);

            return $this->publish($organization, $version, $user);
        });
    }

    /** Vuelve a publicar una versión anterior (queda como una versión nueva en el historial). */
    public function restore(Organization $organization, StoreThemeVersion $previous, User $user): StoreThemeVersion
    {
        $this->authorize($user, 'themes.restore', 'restaurar temas');

        if ($previous->organization_id !== $organization->id) {
            throw new StorefrontRuleException('Esa versión no es de esta tienda.');
        }

        return DB::transaction(function () use ($organization, $previous, $user): StoreThemeVersion {
            $version = $this->newVersion($organization, $previous->theme, $user, 'Restaurada la versión del '.$previous->created_at->timezone('America/Bogota')->format('d/m/Y g:i a'));
            $version->forceFill(['settings' => $previous->settings, 'restored_from_id' => $previous->id])->save();

            return $this->publish($organization, $version, $user);
        });
    }

    /** Vuelve al diseño original de IComez (Tema 01). */
    public function restoreOriginal(Organization $organization, User $user): StoreThemeVersion
    {
        $this->authorize($user, 'themes.restore', 'restaurar temas');

        return DB::transaction(function () use ($organization, $user): StoreThemeVersion {
            $this->discardDrafts($organization);
            $version = $this->newVersion($organization, StoreTheme::Original, $user, 'Restaurado el diseño original');

            return $this->publish($organization, $version, $user);
        });
    }

    /**
     * Tema que ve este usuario: el de su vista previa (si tiene permiso) o el publicado.
     * Los clientes siempre ven el publicado.
     */
    public function themeFor(Organization $organization, ?User $user): StoreTheme
    {
        return $this->previewFor($user) ?? $this->published($organization);
    }

    public function previewFor(?User $user): ?StoreTheme
    {
        if ($user === null || ! $user->can('themes.preview')) {
            return null;
        }

        $value = session(self::PREVIEW_SESSION_KEY);

        return is_string($value) ? StoreTheme::tryFrom($value) : null;
    }

    public function startPreview(StoreTheme $theme, User $user): void
    {
        $this->authorize($user, 'themes.preview', 'ver la vista previa');
        session([self::PREVIEW_SESSION_KEY => $theme->value]);
    }

    public function stopPreview(): void
    {
        session()->forget(self::PREVIEW_SESSION_KEY);
    }

    /** Publica una versión: en una transacción, la anterior pasa a «Anterior» y la tienda cambia. */
    private function publish(Organization $organization, StoreThemeVersion $version, User $user): StoreThemeVersion
    {
        return DB::transaction(function () use ($organization, $version, $user): StoreThemeVersion {
            /** @var Organization $locked */
            $locked = Organization::query()->whereKey($organization->id)->lockForUpdate()->firstOrFail();

            StoreThemeVersion::query()
                ->withoutGlobalScopes()
                ->where('organization_id', $locked->id)
                ->where('status', StoreThemeVersion::PUBLISHED)
                ->whereKeyNot($version->id)
                ->update(['status' => StoreThemeVersion::SUPERSEDED, 'updated_at' => now()]);

            $version->forceFill([
                'status' => StoreThemeVersion::PUBLISHED,
                'published_by' => $user->id,
                'published_at' => now(),
            ])->save();

            $locked->forceFill(['store_theme' => $version->theme])->save();
            $organization->setAttribute('store_theme', $version->theme);

            return $version;
        });
    }

    private function newVersion(Organization $organization, StoreTheme $theme, User $user, ?string $note): StoreThemeVersion
    {
        $version = new StoreThemeVersion;
        $version->forceFill([
            'organization_id' => $organization->id,
            'theme' => $theme,
            'theme_version' => StoreTheme::VERSION,
            'status' => StoreThemeVersion::DRAFT,
            'note' => $note !== null ? mb_substr(trim($note), 0, 250) : null,
            'created_by' => $user->id,
        ])->save();

        return $version;
    }

    private function discardDrafts(Organization $organization): void
    {
        StoreThemeVersion::query()
            ->withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->where('status', StoreThemeVersion::DRAFT)
            ->update(['status' => StoreThemeVersion::DISCARDED, 'updated_at' => now()]);
    }

    private function authorize(User $user, string $permission, string $what): void
    {
        if (! $user->can($permission)) {
            throw new StorefrontRuleException("No tienes permiso para {$what}.");
        }
    }
}
