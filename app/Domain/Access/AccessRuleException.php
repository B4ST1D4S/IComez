<?php

namespace App\Domain\Access;

use DomainException;

/**
 * Una regla de acceso impide la operación. El mensaje es apto para mostrar al usuario.
 */
class AccessRuleException extends DomainException {}
