<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Estados de revisión y publicación del producto (sección 9.1).
 * Las transiciones permitidas están en transitions(); cualquier otra se rechaza.
 */
enum ProductStatus: string implements HasColor, HasLabel
{
    case Imported = 'imported';
    case PendingReview = 'pending_review';
    case Approved = 'approved';
    case Published = 'published';
    case Paused = 'paused';
    case OutOfStock = 'out_of_stock';
    case Outdated = 'outdated';
    case Archived = 'archived';
    case Rejected = 'rejected';

    public function getLabel(): string
    {
        return match ($this) {
            self::Imported => 'Importado',
            self::PendingReview => 'Pendiente de revisión',
            self::Approved => 'Aprobado',
            self::Published => 'Publicado',
            self::Paused => 'Pausado',
            self::OutOfStock => 'Agotado',
            self::Outdated => 'Desactualizado',
            self::Archived => 'Archivado',
            self::Rejected => 'Rechazado',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Published => 'success',
            self::Approved => 'info',
            self::Imported, self::PendingReview => 'warning',
            self::Paused, self::Outdated => 'gray',
            self::OutOfStock, self::Rejected => 'danger',
            self::Archived => 'gray',
        };
    }

    /**
     * Estados a los que se puede pasar desde el estado actual.
     *
     * @return list<self>
     */
    public function transitions(): array
    {
        return match ($this) {
            self::Imported => [self::PendingReview, self::Approved, self::Rejected, self::Archived],
            self::PendingReview => [self::Approved, self::Rejected, self::Archived],
            self::Approved => [self::Published, self::PendingReview, self::Archived],
            self::Published => [self::Paused, self::OutOfStock, self::Outdated, self::Archived],
            self::Paused, self::OutOfStock, self::Outdated => [self::Published, self::Paused, self::Archived],
            self::Rejected => [self::PendingReview, self::Archived],
            self::Archived => [self::PendingReview],
        };
    }

    public function canTransitionTo(self $target): bool
    {
        return $target !== $this && in_array($target, $this->transitions(), true);
    }

    /** Visible en la tienda pública. */
    public function isVisibleInStore(): bool
    {
        return in_array($this, [self::Published, self::OutOfStock], true);
    }
}
