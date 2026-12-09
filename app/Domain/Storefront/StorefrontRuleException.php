<?php

namespace App\Domain\Storefront;

use RuntimeException;

/** Regla del diseño de la tienda que impide una acción; el mensaje se muestra al usuario. */
class StorefrontRuleException extends RuntimeException {}
