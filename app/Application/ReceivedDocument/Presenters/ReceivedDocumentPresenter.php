<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Presenters;

use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\Enums\ReceivedDocumentType;
use App\Domain\ReceivedDocument\ValueObjects\OtherExpense;
use App\Domain\Shared\Money\Contracts\MoneyFormatterInterface;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Number\Contracts\NumberFormatterInterface;
use App\Domain\Shared\Time\Contracts\DateFormatterInterface;
use DateTimeImmutable;

/**
 * Amounts, VAT rates and dates of the received document screens in the user's locale.
 */
final class ReceivedDocumentPresenter
{
    public function __construct(
        private readonly MoneyFormatterInterface $money,
        private readonly DateFormatterInterface $dates,
        private readonly NumberFormatterInterface $numbers,
    ) {}

    /** The translation key of the label of the document's type. */
    public function typeKey(ReceivedDocumentDTO $document): string
    {
        $type = ReceivedDocumentType::of($document->document);

        return 'received_documents.types.' . $type->value;
    }

    /** The translation key of the label of the supplier, who is the payee of an other expense (PRD section 3.1). */
    public function supplierKey(ReceivedDocumentDTO $document): string
    {
        if ($document->document instanceof OtherExpense) {
            return 'received_documents.fields.payee';
        }

        return 'received_documents.fields.supplier';
    }

    public function amount(Money $amount, string $locale): string
    {
        return $this->money->formatWithCode($amount, $locale);
    }

    /** A VAT rate in percent, without the percent sign. */
    public function rate(string $rate, string $locale): string
    {
        return $this->numbers->format($rate, $locale);
    }

    /** Null for a date the document does not have, which the detail shows as a dash. */
    public function date(?DateTimeImmutable $date, string $locale): ?string
    {
        return $date === null ? null : $this->dates->formatDate($date, $locale);
    }
}
