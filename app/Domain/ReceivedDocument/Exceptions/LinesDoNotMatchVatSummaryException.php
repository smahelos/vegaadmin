<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\Exceptions;

use DomainException;

/**
 * Every line of a document with VAT has a rate of its VAT summary, and the line bases of a rate add up to the base
 * of that rate (PRD received documents, 4.2).
 */
final class LinesDoNotMatchVatSummaryException extends DomainException
{
    public function __construct(string $rate)
    {
        parent::__construct(
            'The lines of rate ' . $rate . ' do not add up to the base of the VAT summary',
        );
    }
}
