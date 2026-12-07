<?php

declare(strict_types=1);

namespace App\Domain\Invoice\DTO;

use DateTimeImmutable;

/**
 * What a corrective document prints beyond an invoice (§ 45 odst. 1 ZDPH, PRD issued documents 4.4): the corrected
 * invoice and the reason.
 */
final readonly class PrintableCorrectionDTO
{
    public function __construct(
        public string $invoiceNumber,
        public DateTimeImmutable $invoiceIssueDate,
        public string $reason,
    ) {}
}
