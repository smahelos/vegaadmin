<?php

declare(strict_types=1);

namespace App\Domain\Shared\Money\Exceptions;

use App\Domain\Shared\Money\ValueObjects\Money;
use DomainException;

/** A value that cannot be negative (a unit price, a payment, a received document) received a negative amount. */
final class NegativeAmountException extends DomainException
{
    public function __construct(Money $amount)
    {
        parent::__construct('Amount cannot be negative: ' . $amount);
    }
}
