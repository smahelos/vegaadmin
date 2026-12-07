<?php

declare(strict_types=1);

namespace App\Application\Invoice\Queries;

use App\Application\Invoice\DTO\PdfInvoiceDTO;
use App\Application\Invoice\Support\StoredInvoicePdf;
use App\Domain\Invoice\Contracts\CorrectiveDocumentReadRepositoryInterface;
use App\Domain\Invoice\Exceptions\CorrectiveDocumentNotFoundException;
use App\Domain\Shared\Authorization\ValueObjects\AllOwnersScope;

final class GetIssuedCorrectiveDocumentPdfHandler
{
    public function __construct(
        private readonly CorrectiveDocumentReadRepositoryInterface $documents,
        private readonly StoredInvoicePdf $storedPdf,
    ) {}

    public function handle(GetIssuedCorrectiveDocumentPdf $query, AllOwnersScope $scope): PdfInvoiceDTO
    {
        $document = $this->documents->findById($query->id, $scope);
        // A draft has no stored PDF; the admin downloads only issued documents
        if ($document === null || $document->issue === null) {
            throw new CorrectiveDocumentNotFoundException('Issued corrective document not found');
        }

        return $this->storedPdf->read($document, $document->issue);
    }
}
