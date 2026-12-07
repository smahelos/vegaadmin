<?php

declare(strict_types=1);

namespace App\Domain\Invoice\Contracts;

use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\ValueObjects\CorrectiveDocumentId;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\Shared\Authorization\ValueObjects\AllOwnersScope;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;

interface CorrectiveDocumentReadRepositoryInterface
{
    /** Null when the document does not exist or is outside the scope. */
    public function findById(CorrectiveDocumentId $id, ReadScope|AllOwnersScope $scope): ?CorrectiveDocumentDTO;

    /**
     * Locks only the document's own rows in the surrounding transaction and returns its invoice, so the invoice can
     * be locked before anything else of the document is read; null outside the scope.
     */
    public function invoiceIdForUpdate(CorrectiveDocumentId $id, WriteScope $scope): ?InvoiceId;

    /** Locks and rereads the document in the surrounding transaction; null outside the scope. */
    public function findByIdForUpdate(CorrectiveDocumentId $id, WriteScope $scope): ?CorrectiveDocumentDTO;

    /**
     * Drafts and issued documents, in the order they were created.
     *
     * @return list<CorrectiveDocumentDTO>
     */
    public function listForInvoice(InvoiceId $invoiceId, ReadScope $scope): array;
}
