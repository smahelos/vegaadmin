<?php

declare(strict_types=1);

namespace App\Domain\Invoice\Exceptions;

use App\Domain\Invoice\ValueObjects\DocumentLineId;
use DomainException;

/**
 * No quantity of the current state of an invoice may cross zero (D-050, point 14): a line is at most cancelled.
 */
final class CorrectionBelowZeroException extends DomainException
{
    public function __construct(
        public readonly DocumentLineId $lineId,
    ) {
        parent::__construct(
            'A correction would bring the quantity of line ' . $lineId->value . ' below zero',
        );
    }
}
