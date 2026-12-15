<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\DTO;

use App\Domain\Party\DTO\DocumentParties;
use App\Domain\ReceivedDocument\ValueObjects\OtherExpense;
use App\Domain\ReceivedDocument\ValueObjects\Receipt;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentLine;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedInvoice;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedTaxDocument;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\User\ValueObjects\UserId;
use DateTimeImmutable;

final readonly class ReceivedDocumentDTO
{
    /** @param list<string> $attachments */
    public function __construct(
        public ReceivedDocumentId $id,
        public UserId $userId,
        public DocumentParties $parties,
        public ReceivedInvoice|Receipt|OtherExpense $document,
        public ?string $reference,
        public ?string $note,
        public array $attachments,
    ) {}

    /** What a received invoice and a receipt share; an other expense has none. */
    public function taxDocument(): ?ReceivedTaxDocument
    {
        $document = $this->document;

        return $document instanceof OtherExpense ? null : $document->document;
    }

    /** The supplier's number of a tax document; an other expense has none. */
    public function number(): ?string
    {
        $document = $this->document;

        return $document instanceof OtherExpense ? null : $document->document->number;
    }

    /** The DUZP of a tax document, the date of an other expense: the date the list shows and sorts by. */
    public function date(): DateTimeImmutable
    {
        $document = $this->document;

        return $document instanceof OtherExpense ? $document->date : $document->document->taxPointDate;
    }

    /** Only a received invoice has a due date, and it may leave it out. */
    public function dueDate(): ?DateTimeImmutable
    {
        $document = $this->document;

        return $document instanceof ReceivedInvoice ? $document->dueDate : null;
    }

    public function total(): Money
    {
        $document = $this->document;

        return $document instanceof OtherExpense ? $document->total : $document->document->total;
    }

    /** @return list<ReceivedDocumentLine> */
    public function lines(): array
    {
        $document = $this->document;

        return $document instanceof OtherExpense ? $document->lines : $document->document->lines;
    }
}
