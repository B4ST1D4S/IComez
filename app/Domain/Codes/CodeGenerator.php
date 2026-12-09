<?php

namespace App\Domain\Codes;

use Illuminate\Support\Facades\DB;

/**
 * Genera códigos visibles (PROV-00001, PED-2026-000123…) de forma segura ante
 * concurrencia: un único UPSERT atómico en PostgreSQL incrementa el contador.
 * Nunca se calcula "último + 1" en la aplicación (sección 29.2).
 */
class CodeGenerator
{
    public function next(int $organizationId, string $prefix, int $digits, bool $yearly = false): string
    {
        $year = $yearly ? (int) now('America/Bogota')->format('Y') : 0;

        $row = DB::selectOne(
            'INSERT INTO code_sequences (organization_id, prefix, year, last_number, created_at, updated_at)
             VALUES (?, ?, ?, 1, now(), now())
             ON CONFLICT (organization_id, prefix, year)
             DO UPDATE SET last_number = code_sequences.last_number + 1, updated_at = now()
             RETURNING last_number',
            [$organizationId, $prefix, $year],
        );

        $number = str_pad((string) $row->last_number, $digits, '0', STR_PAD_LEFT);

        return $yearly ? "{$prefix}-{$year}-{$number}" : "{$prefix}-{$number}";
    }
}
