<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\ValueObjects;

use DateTimeImmutable;

/**
 * A tax document a supplier issued to the business (D-051, point 5).
 */
final readonly class ReceivedInvoice
{
    public function __construct(
        public ReceivedTaxDocument $document,
        public ?DateTimeImmutable $dueDate,
    ) {}
}
