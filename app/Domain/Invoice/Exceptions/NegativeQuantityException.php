<?php

declare(strict_types=1);

namespace App\Domain\Invoice\Exceptions;

use DomainException;

final class NegativeQuantityException extends DomainException
{
    public function __construct(string $quantity)
    {
        parent::__construct('An invoice line quantity cannot be negative: ' . $quantity);
    }
}
