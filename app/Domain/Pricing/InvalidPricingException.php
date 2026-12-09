<?php

namespace App\Domain\Pricing;

use DomainException;

/** Se lanza cuando los parámetros de precio no permiten calcular un precio válido. */
class InvalidPricingException extends DomainException {}
