<?php

declare(strict_types=1);

namespace App\Domain\Invoice\Contracts;

use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\DTO\CorrectiveDocumentWriteData;
use App\Domain\Invoice\DTO\CorrectiveLineWriteData;
use App\Domain\Invoice\DTO\InvoiceIssue;
use App\Domain\Invoice\Exceptions\InvoiceNumberTakenException;
use App\Domain\Invoice\ValueObjects\CorrectiveDocumentId;
use App\Domain\Invoice\ValueObjects\StoredPdf;
use App\Domain\Party\DTO\DocumentParties;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Tax\ValueObjects\VatLine;

interface CorrectiveDocumentWriteRepositoryInterface
{
    /** @param  list<CorrectiveLineWriteData>  $lines */
    public function create(
        WriteScope $scope,
        CorrectiveDocumentWriteData $data,
        DocumentParties $parties,
        Money $total,
        array $lines,
    ): CorrectiveDocumentDTO;

    /**
     * Replaces the reason, the parties, the total and the lines of a draft.
     *
     * @param  list<CorrectiveLineWriteData>  $lines
     */
    public function update(
        CorrectiveDocumentId $id,
        WriteScope $scope,
        CorrectiveDocumentWriteData $data,
        DocumentParties $parties,
        Money $total,
        array $lines,
    ): CorrectiveDocumentDTO;

    /**
     * Stores what issuing fixed and the VAT lines of the differences by rate.
     *
     * @param  list<VatLine>  $vatLines
     *
     * @throws InvoiceNumberTakenException when another document of the owner has the number
     */
    public function issue(
        CorrectiveDocumentId $id,
        WriteScope $scope,
        InvoiceIssue $issue,
        array $vatLines,
    ): CorrectiveDocumentDTO;

    /** Stores the PDF rendered at issue, inside the issuing transaction. */
    public function storePdf(
        CorrectiveDocumentId $id,
        WriteScope $scope,
        StoredPdf $pdf,
    ): CorrectiveDocumentDTO;

    /** Deletes the draft with its lines. */
    public function delete(CorrectiveDocumentId $id, WriteScope $scope): void;
}
