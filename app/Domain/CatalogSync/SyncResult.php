<?php

namespace App\Domain\CatalogSync;

/**
 * Resumen de una sincronización para mostrar en el panel y guardar en la fuente.
 */
final class SyncResult
{
    public int $received = 0;

    public int $created = 0;

    public int $updated = 0;

    public int $costChanged = 0;

    public int $markedOutOfStock = 0;

    public int $skippedCategories = 0;

    /** Productos que aparecieron en el proveedor por primera vez y no se importaron. */
    public int $discovered = 0;

    public int $backInStock = 0;

    /** @var array{repriced: int, paused: int, resumed: int, published: int} Lo que resolvió solo el piloto automático (ADR-018). */
    public array $autopilot = ['repriced' => 0, 'paused' => 0, 'resumed' => 0, 'published' => 0];

    /** Registro de la sincronización (novedades en el panel). */
    public ?int $runId = null;

    /** @var list<string> */
    public array $warnings = [];

    public function status(): string
    {
        return $this->warnings === [] ? 'ok' : 'warning';
    }

    /** @return array<string, int> */
    public function stats(): array
    {
        return [
            'received' => $this->received,
            'created' => $this->created,
            'updated' => $this->updated,
            'cost_changed' => $this->costChanged,
            'out_of_stock' => $this->markedOutOfStock,
            'skipped' => $this->skippedCategories,
            'discovered' => $this->discovered,
            'back_in_stock' => $this->backInStock,
        ];
    }

    public function summary(): string
    {
        $text = "{$this->received} productos leídos · {$this->created} nuevos · {$this->costChanged} con cambio de costo · {$this->markedOutOfStock} agotados · {$this->backInStock} volvieron · {$this->skippedCategories} en categorías no elegidas";

        $auto = $this->autopilot;

        if (array_sum($auto) > 0) {
            $text .= ". Automático: {$auto['published']} publicados, {$auto['repriced']} precios ajustados, {$auto['paused']} agotados, {$auto['resumed']} reactivados";
        }

        return $this->warnings === [] ? $text : $text.'. Avisos: '.implode(' ', $this->warnings);
    }

    /** Cantidad de novedades que conviene revisar. */
    public function noveltyCount(): int
    {
        return $this->created + $this->costChanged + $this->markedOutOfStock + $this->backInStock + $this->discovered;
    }
}
