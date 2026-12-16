<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\DTO;

use App\Domain\Party\DTO\DocumentAccountDTO;
use App\Domain\Party\DTO\DocumentPartyDTO;
use App\Domain\Party\ValueObjects\BankAccountId;
use App\Domain\Party\ValueObjects\BusinessId;
use App\Domain\Party\ValueObjects\ContactId;
use App\Domain\ReceivedDocument\ValueObjects\OtherExpense;
use App\Domain\ReceivedDocument\ValueObjects\Receipt;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentLine;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedInvoice;
use App\Domain\Shared\File\DTO\IncomingFile;
use App\Domain\Shared\Tax\ValueObjects\VatLine;

final readonly class ReceivedDocumentWriteData
{
    /**
     * @param  list<IncomingFile>  $uploads
     * @param  list<string>  $removedAttachments
     */
    public function __construct(
        public BusinessId $businessId,
        public ?ContactId $contactId,
        public ?BankAccountId $bankAccountId,
        public DocumentPartyDTO $supplier,
        public ?DocumentAccountDTO $account,
        public ReceivedInvoice|Receipt|OtherExpense $document,
        public ?string $reference,
        public ?string $note,
        public array $uploads = [],
        public array $removedAttachments = [],
        public ?IncomingFile $supplierLogo = null,
        public bool $saveSupplierToContacts = false,
    ) {}

    /** @return list<ReceivedDocumentLine> */
    public function lines(): array
    {
        $document = $this->document;

        return $document instanceof OtherExpense ? $document->lines : $document->document->lines;
    }

    /** @return list<VatLine> the VAT summary, empty on a document without VAT */
    public function vatLines(): array
    {
        $document = $this->document;

        return $document instanceof OtherExpense ? [] : $document->document->vatLines;
    }
}
