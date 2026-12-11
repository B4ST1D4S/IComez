<?php

namespace App\Domain\CatalogSync;

/**
 * Producto tal como lo publica el catálogo del proveedor, ya normalizado. Es el formato común
 * de todos los conectores (vercatalogo, Treinta): así la sincronización trata igual a todos.
 */
final readonly class ExternalProduct
{
    /**
     * @param  int  $unitCost  Costo por unidad sin IVA, en pesos (en Treinta: el precio «Mayorista»).
     * @param  list<string>  $imageUrls
     * @param  ?int  $reportedQuantity  Cantidad que el proveedor dice tener (null = no la publica).
     * @param  ?int  $referencePrice  Precio al público que sugiere el proveedor (Treinta: «Detal»); solo referencia interna.
     * @param  ?string  $description  Descripción del proveedor para el producto nuevo.
     * @param  ?string  $fingerprint  Huella de lo que muestra la lista (Treinta): si no cambia, no se abre la ficha.
     * @param  ?string  $reference  Referencia o modelo que el proveedor publica aparte del nombre (p. ej. «HK-17PRO»).
     */
    public function __construct(
        public string $externalId,
        public string $name,
        public string $category,
        public int $unitCost,
        public ?string $packInfo,
        public array $imageUrls,
        public bool $isVisible,
        public ?int $reportedQuantity = null,
        public ?int $referencePrice = null,
        public ?string $description = null,
        public ?string $fingerprint = null,
        public ?string $reference = null,
    ) {}

    /** El proveedor no publicó precio: se importa con costo pendiente (lo registra él en IComez). */
    public function hasCost(): bool
    {
        return $this->unitCost > 0;
    }

    /** Se puede vender: visible y, si publica cantidad, con existencias. */
    public function isAvailable(): bool
    {
        return $this->isVisible && ($this->reportedQuantity === null || $this->reportedQuantity > 0);
    }
}
