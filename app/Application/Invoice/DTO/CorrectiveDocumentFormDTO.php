<?php

declare(strict_types=1);

namespace App\Application\Invoice\DTO;

use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\DTO\InvoiceDTO;
use App\Domain\Invoice\ValueObjects\InvoiceCurrentState;

/**
 * The corrective document form: the issued invoice, its current state the differences start from, and the draft
 * being edited (null for a new one).
 */
final readonly class CorrectiveDocumentFormDTO
{
    /**
     * @param  array<int, string>  $taxRates  VAT rate in percent by id, offered to an added line of a payer
     */
    public function __construct(
        public InvoiceDTO $invoice,
        public InvoiceCurrentState $state,
        public ?CorrectiveDocumentDTO $draft,
        public array $taxRates,
    ) {}
}
