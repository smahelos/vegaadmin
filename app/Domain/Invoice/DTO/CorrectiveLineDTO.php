<?php

declare(strict_types=1);

namespace App\Domain\Invoice\DTO;

use App\Domain\Invoice\ValueObjects\DocumentLineId;

/**
 * A difference line of a corrective document: a signed quantity of the line it changes, or an added line
 * (D-050, point 14).
 */
final readonly class CorrectiveLineDTO
{
    /**
     * @param  DocumentLineId|null  $correctedLineId  The invoice line, or the line an earlier corrective document added;
     *                                                null for an added line
     */
    public function __construct(
        public InvoiceProductDTO $line,
        public ?DocumentLineId $correctedLineId,
    ) {}
}
