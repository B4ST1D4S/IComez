<?php

namespace App\Domain\Catalog;

use DomainException;

/**
 * Una regla de negocio del catálogo impide la operación. El mensaje es apto para mostrar al usuario.
 */
class CatalogRuleException extends DomainException
{
    /**
     * @param  list<string>  $reasons
     */
    public function __construct(string $message, public readonly array $reasons = [])
    {
        parent::__construct($reasons === [] ? $message : $message.' '.implode(' ', $reasons));
    }
}
