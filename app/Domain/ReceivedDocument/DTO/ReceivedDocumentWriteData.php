<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\DTO;

use App\Domain\Party\DTO\DocumentAccountDTO;
use App\Domain\Party\DTO\DocumentPartyDTO;
use App\Domain\Party\ValueObjects\BankAccountId;
use App\Domain\Party\ValueObjects\BusinessId;
use App\Domain\Party\ValueObjects\ContactId;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\Shared\File\DTO\IncomingFile;
use App\Domain\Shared\Money\Exceptions\NegativeAmountException;
use App\Domain\Shared\Money\ValueObjects\Money;
use DateTimeImmutable;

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
        public DateTimeImmutable $date,
        public Money $amount,
        public ReceivedDocumentCategoryId $categoryId,
        public ?int $paymentMethodId,
        public ?string $referenceNumber,
        public ?string $description,
        public Money $taxAmount,
        public bool $taxIncluded,
        public ?int $statusId,
        public array $uploads = [],
        public array $removedAttachments = [],
        public ?IncomingFile $supplierLogo = null,
        public bool $removeSupplierLogo = false,
    ) {
        // Received corrective documents (step 13) decide whether a received document may be negative
        if ($amount->isNegative()) {
            throw new NegativeAmountException($amount);
        }
        if ($taxAmount->isNegative()) {
            throw new NegativeAmountException($taxAmount);
        }
    }
}
