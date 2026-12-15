<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\Exceptions;

use App\Domain\Shared\Money\ValueObjects\Money;
use DomainException;

/**
 * The line amounts of a document without VAT add up to its total (PRD received documents, 4.3).
 */
final class LinesDoNotMatchTotalException extends DomainException
{
    public function __construct(Money $lines, Money $total)
    {
        parent::__construct('The lines add up to ' . $lines . ', the total is ' . $total);
    }
}
