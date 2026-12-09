<?php

namespace App\Domain\Orders;

use DomainException;

/**
 * Una regla de pedidos o pagos impide la operación. El mensaje es apto para mostrar al usuario.
 */
class OrderRuleException extends DomainException
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(string $message, public readonly array $reasons = [])
    {
        parent::__construct($reasons === [] ? $message : $message.' '.implode(' ', $reasons));
    }
}
