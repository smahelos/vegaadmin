<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\Exceptions;

use App\Domain\Shared\Money\ValueObjects\Money;
use DomainException;

/**
 * A simplified tax document is issued up to 10 000 Kč (§ 30 ZDPH); a receipt in another currency is not checked
 * until exchange rates exist (step 16).
 */
final class ReceiptAboveLimitException extends DomainException
{
    public function __construct(Money $total)
    {
        parent::__construct('A receipt cannot exceed 10000 CZK: ' . $total);
    }
}
