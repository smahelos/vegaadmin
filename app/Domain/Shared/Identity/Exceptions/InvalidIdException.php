<?php

declare(strict_types=1);

namespace App\Domain\Shared\Identity\Exceptions;

use DomainException;

/** An id value object received a value that cannot identify a record (zero or negative). */
final class InvalidIdException extends DomainException
{
    public function __construct(string $entity, int $value)
    {
        parent::__construct("A {$entity} id must be positive, got: {$value}");
    }
}
