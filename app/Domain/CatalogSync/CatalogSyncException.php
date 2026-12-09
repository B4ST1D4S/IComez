<?php

namespace App\Domain\CatalogSync;

use RuntimeException;

/**
 * La sincronización no se pudo hacer (sin autorización, proveedor caído, formato inesperado).
 * El mensaje es apto para mostrar al usuario.
 */
class CatalogSyncException extends RuntimeException {}
