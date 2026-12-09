<?php

namespace App\Domain\Orders\StockCheckers;

use RuntimeException;

/** La API del proveedor no respondió o su respuesta no es confiable: se le pregunta por enlace. */
class StockCheckFailed extends RuntimeException {}
