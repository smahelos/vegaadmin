<?php

declare(strict_types=1);

namespace Tests\Support\Fakes\Invoice;

use App\Domain\Invoice\Contracts\CorrectiveDocumentWriteRepositoryInterface;
use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\DTO\CorrectiveDocumentWriteData;
use App\Domain\Invoice\DTO\InvoiceIssue;
use App\Domain\Invoice\ValueObjects\CorrectiveDocumentId;
use App\Domain\Invoice\ValueObjects\StoredPdf;
use App\Domain\Party\DTO\DocumentParties;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Money\ValueObjects\Money;
use RuntimeException;

/** The real repository, except that recording the stored PDF fails after the file was written. */
final class PdfRefusingCorrectiveDocumentRepository implements CorrectiveDocumentWriteRepositoryInterface
{
    public function __construct(
        private readonly CorrectiveDocumentWriteRepositoryInterface $documents,
    ) {}

    public function create(
        WriteScope $scope,
        CorrectiveDocumentWriteData $data,
        DocumentParties $parties,
        Money $total,
        array $lines,
    ): CorrectiveDocumentDTO {
        return $this->documents->create(
            $scope,
            $data,
            $parties,
            $total,
            $lines,
        );
    }

    public function update(
        CorrectiveDocumentId $id,
        WriteScope $scope,
        CorrectiveDocumentWriteData $data,
        DocumentParties $parties,
        Money $total,
        array $lines,
    ): CorrectiveDocumentDTO {
        return $this->documents->update(
            $id,
            $scope,
            $data,
            $parties,
            $total,
            $lines,
        );
    }

    public function issue(
        CorrectiveDocumentId $id,
        WriteScope $scope,
        InvoiceIssue $issue,
        array $vatLines,
    ): CorrectiveDocumentDTO {
        return $this->documents->issue(
            $id,
            $scope,
            $issue,
            $vatLines,
        );
    }

    public function storePdf(
        CorrectiveDocumentId $id,
        WriteScope $scope,
        StoredPdf $pdf,
    ): CorrectiveDocumentDTO {
        throw new RuntimeException('The stored PDF could not be recorded');
    }

    public function delete(CorrectiveDocumentId $id, WriteScope $scope): void
    {
        $this->documents->delete($id, $scope);
    }
}
