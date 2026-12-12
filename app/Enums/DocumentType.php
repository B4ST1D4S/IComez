<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Tipo de documento de identidad de una persona (vendedores). */
enum DocumentType: string implements HasLabel
{
    case CitizenId = 'CC';
    case ForeignerId = 'CE';
    case TemporaryProtectionPermit = 'PPT';
    case Passport = 'PA';

    public function getLabel(): string
    {
        return match ($this) {
            self::CitizenId => 'Cédula de ciudadanía',
            self::ForeignerId => 'Cédula de extranjería',
            self::TemporaryProtectionPermit => 'Permiso por protección temporal (PPT)',
            self::Passport => 'Pasaporte',
        };
    }
}
