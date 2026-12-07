<?php

declare(strict_types=1);

namespace App\Application\Invoice\Queries;

use App\Application\Invoice\Contracts\InvoicePdfRendererInterface;
use App\Application\Invoice\DTO\PdfInvoiceDTO;
use App\Application\Invoice\Support\StoredInvoicePdf;
use App\Domain\Invoice\Contracts\CorrectiveDocumentReadRepositoryInterface;
use App\Domain\Invoice\Contracts\InvoicePrintDataBuilderInterface;
use App\Domain\Invoice\Exceptions\CorrectiveDocumentNotFoundException;
use App\Domain\Party\Contracts\BusinessReadRepositoryInterface;
use App\Domain\Party\Exceptions\BusinessNotFoundException;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;

/** An issued corrective document returns its stored PDF; a draft renders its preview (D-050, points 2 and 8). */
final class GetCorrectiveDocumentPdfHandler
{
    public function __construct(
        private readonly CorrectiveDocumentReadRepositoryInterface $documents,
        private readonly InvoicePrintDataBuilderInterface $printData,
        private readonly BusinessReadRepositoryInterface $businesses,
        private readonly InvoicePdfRendererInterface $renderer,
        private readonly StoredInvoicePdf $storedPdf,
    ) {}

    public function handle(GetCorrectiveDocumentPdf $query, ReadScope $scope): PdfInvoiceDTO
    {
        $document = $this->documents->findById($query->id, $scope)
            ?? throw new CorrectiveDocumentNotFoundException('Corrective document not accessible for user');
        if ($document->issue !== null) {
            return $this->storedPdf->read($document, $document->issue);
        }
        $businessId = $document->parties->businessId;
        $business = $this->businesses->findById($businessId, $scope)
            ?? throw new BusinessNotFoundException($businessId);
        $printable = $this->printData->buildCorrection(
            $document,
            $business->invoicing,
        );
        $locale = $document->language->value;

        return new PdfInvoiceDTO(
            'opravny-doklad-' . $query->id->value . '.pdf',
            $this->renderer->render($printable, $locale),
            $locale,
        );
    }
}
