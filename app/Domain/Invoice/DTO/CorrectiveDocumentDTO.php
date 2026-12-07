<?php

declare(strict_types=1);

namespace App\Domain\Invoice\DTO;

use App\Domain\Invoice\Enums\InvoiceTemplate;
use App\Domain\Invoice\ValueObjects\CorrectiveDocumentId;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\Invoice\ValueObjects\InvoiceNumber;
use App\Domain\Invoice\ValueObjects\InvoiceTotals;
use App\Domain\Party\DTO\DocumentParties;
use App\Domain\Payment\ValueObjects\PaymentMethodId;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Translation\Enums\Language;
use DateTimeImmutable;

/**
 * A corrective document of an issued invoice (D-050, points 12–16): only the differences, with the VAT payer flag,
 * currency, language, template and account of the invoice.
 */
final readonly class CorrectiveDocumentDTO
{
    /**
     * @param  InvoiceTotals  $totals  Of the differences: computed from the lines of a draft, stored at issue
     * @param  Money  $totalAmount  The stored difference in total; negative when it lowers the price
     * @param  list<CorrectiveLineDTO>  $lines
     * @param  InvoiceIssue|null  $issue  Null for a draft; its tax point date is the day of the correction
     */
    public function __construct(
        public CorrectiveDocumentId $id,
        public InvoiceId $invoiceId,
        public InvoiceNumber $invoiceNumber,
        public DateTimeImmutable $invoiceIssueDate,
        public string $reason,
        public DocumentParties $parties,
        public ?string $constantSymbol,
        public ?string $specificSymbol,
        public int $dueIn,
        public InvoiceTotals $totals,
        public Money $totalAmount,
        public ?PaymentMethodId $paymentMethodId,
        public InvoiceTemplate $template,
        public Language $language,
        public bool $vatPayer,
        public array $lines,
        public ?InvoiceIssue $issue,
    ) {}

    /** @return list<InvoiceProductDTO> */
    public function items(): array
    {
        $items = [];
        foreach ($this->lines as $line) {
            $items[] = $line->line;
        }

        return $items;
    }
}
