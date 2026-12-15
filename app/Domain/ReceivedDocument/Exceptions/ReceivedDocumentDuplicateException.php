<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\Exceptions;

use DomainException;
use Throwable;

/**
 * The owner already has a received document with the same supplier's company number and document number
 * (D-051, point 11).
 */
final class ReceivedDocumentDuplicateException extends DomainException
{
    public function __construct(string $number, ?Throwable $previous = null)
    {
        parent::__construct(
            'A received document with number ' . $number . ' of this supplier already exists',
            0,
            $previous,
        );
    }
}
