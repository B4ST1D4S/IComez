<?php

namespace App\Livewire\Concerns;

/**
 * Lista continua (D-42): al llegar al final se cargan solos los siguientes registros, sin
 * tener que pulsar «Página siguiente». Se muestra N veces el tamaño de página, con un tope
 * para no cargar miles de filas de golpe.
 */
trait LoadsMoreOnScroll
{
    /** Cuántos bloques de registros se ven (1 = solo la primera tanda). */
    public int $loadedChunks = 1;

    protected int $maxLoadedChunks = 40;

    /** Carga la siguiente tanda (la llama el aviso «Continuar» al verse en pantalla). */
    public function loadMore(): void
    {
        $this->loadedChunks = min($this->loadedChunks + 1, $this->maxLoadedChunks);
    }

    /** Vuelve a la primera tanda (al cambiar filtros, búsqueda u orden). */
    protected function resetLoadedChunks(): void
    {
        $this->loadedChunks = 1;
    }

    /** Registros a mostrar: el tamaño de página por las tandas cargadas. */
    protected function loadedPerPage(int $chunkSize): int
    {
        return $chunkSize * max(1, min($this->loadedChunks, $this->maxLoadedChunks));
    }
}
