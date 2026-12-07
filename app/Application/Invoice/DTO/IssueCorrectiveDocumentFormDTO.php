<?php

declare(strict_types=1);

namespace App\Application\Invoice\DTO;

use App\Domain\Invoice\ValueObjects\InvoiceNumber;
use App\Domain\Shared\Money\ValueObjects\Money;
use DateTimeImmutable;

/**
 * What the issue dialog of a corrective document is prefilled with (D-050, point 10) and shows: the difference,
 * whether the document cancels the whole invoice, and whether the 15-day delivery deadline of a payer applies
 * (§ 42 odst. 5 ZDPH).
 */
final readonly class IssueCorrectiveDocumentFormDTO
{
    public function __construct(
        public InvoiceNumber $number,
        public DateTimeImmutable $issueDate,
        public Money $difference,
        public bool $cancelsInvoice,
        public bool $vatPayer,
    ) {}
}
