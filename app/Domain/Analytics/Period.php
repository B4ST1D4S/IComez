<?php

namespace App\Domain\Analytics;

use Carbon\CarbonImmutable;

/**
 * Periodo de las estadísticas en hora de Colombia: [desde, hasta). Las fechas se guardan
 * en UTC, así que las consultas usan utcFrom()/utcTo().
 */
final readonly class Period
{
    public const TIMEZONE = 'America/Bogota';

    /** @var array<string, string> */
    public const OPTIONS = [
        'today' => 'Hoy',
        '7d' => 'Últimos 7 días',
        '30d' => 'Últimos 30 días',
        'this_month' => 'Este mes',
        'last_month' => 'Mes pasado',
        '90d' => 'Últimos 90 días',
        'year' => 'Este año',
    ];

    public function __construct(public CarbonImmutable $from, public CarbonImmutable $to, public string $label) {}

    public static function fromKey(?string $key): self
    {
        $today = CarbonImmutable::now(self::TIMEZONE)->startOfDay();
        $tomorrow = $today->addDay();
        $key = array_key_exists((string) $key, self::OPTIONS) ? (string) $key : '30d';

        [$from, $to] = match ($key) {
            'today' => [$today, $tomorrow],
            '7d' => [$today->subDays(6), $tomorrow],
            'this_month' => [$today->startOfMonth(), $tomorrow],
            'last_month' => [$today->subMonthNoOverflow()->startOfMonth(), $today->startOfMonth()],
            '90d' => [$today->subDays(89), $tomorrow],
            'year' => [$today->startOfYear(), $tomorrow],
            default => [$today->subDays(29), $tomorrow],
        };

        return new self($from, $to, self::OPTIONS[$key]);
    }

    /** Periodo anterior de la misma duración (para comparar). */
    public function previous(): self
    {
        $days = $this->days();

        return new self($this->from->subDays($days), $this->from, 'periodo anterior');
    }

    public function days(): int
    {
        return max(1, (int) round($this->from->diffInDays($this->to)));
    }

    public function utcFrom(): string
    {
        return $this->from->utc()->toDateTimeString();
    }

    public function utcTo(): string
    {
        return $this->to->utc()->toDateTimeString();
    }

    /** @return list<string> Fechas Y-m-d del periodo. */
    public function dates(): array
    {
        $dates = [];

        for ($day = $this->from; $day->lessThan($this->to); $day = $day->addDay()) {
            $dates[] = $day->toDateString();
        }

        return $dates;
    }

    /** Expresión SQL (PostgreSQL) que pasa una columna UTC a la hora de Colombia. */
    public static function local(string $column): string
    {
        return "({$column} AT TIME ZONE 'UTC' AT TIME ZONE '".self::TIMEZONE."')";
    }
}
