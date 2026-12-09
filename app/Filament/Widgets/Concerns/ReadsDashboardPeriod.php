<?php

namespace App\Filament\Widgets\Concerns;

use App\Domain\Analytics\Period;
use Filament\Widgets\Concerns\InteractsWithPageFilters;

/**
 * Los widgets del inicio leen el periodo elegido arriba y solo los ve quien tiene
 * reports.view (ADR-017).
 */
trait ReadsDashboardPeriod
{
    use InteractsWithPageFilters;

    public static function canView(): bool
    {
        return auth()->user()?->can('reports.view') ?? false;
    }

    protected function period(): Period
    {
        $key = $this->pageFilters['period'] ?? null;

        return Period::fromKey(is_string($key) ? $key : null);
    }

    protected static function cop(int $value): string
    {
        return ($value < 0 ? '-$' : '$').number_format(abs($value), 0, ',', '.');
    }

    /** Número compacto: 1.250.000 → 1,3 M; 18.400 → 18,4 mil. */
    protected static function compact(int $value): string
    {
        return match (true) {
            abs($value) >= 1_000_000 => number_format($value / 1_000_000, 1, ',', '.').' M',
            abs($value) >= 10_000 => number_format($value / 1_000, 1, ',', '.').' mil',
            default => number_format($value, 0, ',', '.'),
        };
    }
}
