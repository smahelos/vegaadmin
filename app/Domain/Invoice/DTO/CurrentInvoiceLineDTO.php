<?php

declare(strict_types=1);

namespace App\Domain\Invoice\DTO;

use App\Domain\Invoice\ValueObjects\Quantity;

/**
 * A line of the current state of an invoice: an invoice line or a line an issued corrective document added, with
 * its quantity after all issued corrections.
 */
final readonly class CurrentInvoiceLineDTO
{
    public function __construct(
        public InvoiceProductDTO $line,
        public Quantity $quantity,
    ) {}

    public function isCancelled(): bool
    {
        return $this->quantity->isZero();
    }
}
