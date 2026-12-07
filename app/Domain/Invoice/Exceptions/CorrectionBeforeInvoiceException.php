<?php

declare(strict_types=1);

namespace App\Domain\Invoice\Exceptions;

use DateTimeImmutable;
use DomainException;

/**
 * A correction cannot precede the invoice it corrects: neither its issue date nor the day of the correction lies
 * before the invoice's issue date.
 */
final class CorrectionBeforeInvoiceException extends DomainException
{
    /**
     * @param  bool  $ofCorrectionDay  The day of the correction is before the invoice, not the issue date
     */
    public function __construct(
        public readonly DateTimeImmutable $invoiceDate,
        public readonly bool $ofCorrectionDay,
    ) {
        parent::__construct(
            'A corrective document cannot be dated before the issue date of its invoice',
        );
    }
}
