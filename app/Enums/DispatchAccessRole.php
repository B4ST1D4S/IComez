<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Quién entra al mini módulo de guías del proveedor y qué ve (D-41). Cada persona tiene su
 * enlace: menos pantallas, menos errores y el historial dice quién hizo qué.
 */
enum DispatchAccessRole: string implements HasLabel
{
    /** Encargado del proveedor: todo (existencias, despachos, pagos). */
    case Manager = 'manager';
    /** Quien le transfiere a IComez lo recaudado. */
    case Payments = 'payments';
    /** Mensajero: sus entregas, sin costos. */
    case Courier = 'courier';

    public function getLabel(): string
    {
        return match ($this) {
            self::Manager => 'Encargado de guías',
            self::Payments => 'Pagos a IComez',
            self::Courier => 'Mensajero',
        };
    }

    /** Palabra corta para el historial: «Juan (mensajero)». */
    public function shortLabel(): string
    {
        return match ($this) {
            self::Manager => 'encargado',
            self::Payments => 'pagos',
            self::Courier => 'mensajero',
        };
    }

    /**
     * Pestañas que ve (claves de `DispatchGuides::TABS`).
     *
     * @return list<string>
     */
    public function tabs(): array
    {
        return match ($this) {
            self::Manager => ['open', 'dispatched', 'incident', 'to_pay', 'paid', 'closed'],
            self::Payments => ['to_pay', 'paid'],
            self::Courier => ['open', 'dispatched', 'incident'],
        };
    }

    /** Ve su costo, su domicilio y lo que transfiere a IComez. */
    public function seesMoney(): bool
    {
        return $this !== self::Courier;
    }

    public function canReportPayment(): bool
    {
        return $this !== self::Courier;
    }

    /** Estados que puede marcar. El mensajero no acepta ni niega existencias. */
    public function canMoveTo(SupplierDispatchStatus $state): bool
    {
        return match ($this) {
            self::Manager => true,
            self::Payments => false,
            self::Courier => in_array($state, [SupplierDispatchStatus::Dispatched, SupplierDispatchStatus::Delivered, SupplierDispatchStatus::Incident, SupplierDispatchStatus::Returned], true),
        };
    }

    public function canAnnotate(): bool
    {
        return $this !== self::Payments;
    }

    /** Asigna el mensajero de cada guía y le envía la guía por WhatsApp (D-47). */
    public function canAssignCourier(): bool
    {
        return $this === self::Manager;
    }
}
