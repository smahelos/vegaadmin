<?php

declare(strict_types=1);

namespace App\Application\Invoice\Commands;

use App\Application\Invoice\Contracts\InvoicePdfRendererInterface;
use App\Domain\Invoice\Contracts\CorrectiveDocumentWriteRepositoryInterface;
use App\Domain\Invoice\Contracts\DocumentPdfStorageInterface;
use App\Domain\Invoice\Contracts\InvoicePrintDataBuilderInterface;
use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\Services\CorrectiveDocumentService;
use App\Domain\Invoice\ValueObjects\StoredPdf;
use App\Domain\Party\Contracts\BusinessReadRepositoryInterface;
use App\Domain\Party\Exceptions\BusinessNotFoundException;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Database\Contracts\TransactionBoundaryInterface;
use App\Domain\Shared\Time\Contracts\ClockInterface;

/**
 * Issues a corrective document like an invoice (D-050, points 8 and 13): number, rows and the stored PDF in one
 * transaction. The register entry is the business's of this moment; the VAT payer flag stays the invoice's.
 */
final class IssueCorrectiveDocumentHandler
{
    public function __construct(
        private readonly CorrectiveDocumentService $correctiveDocuments,
        private readonly CorrectiveDocumentWriteRepositoryInterface $documents,
        private readonly BusinessReadRepositoryInterface $businesses,
        private readonly ClockInterface $clock,
        private readonly InvoicePrintDataBuilderInterface $printData,
        private readonly InvoicePdfRendererInterface $renderer,
        private readonly DocumentPdfStorageInterface $storage,
        private readonly TransactionBoundaryInterface $transactions,
    ) {}

    public function handle(IssueCorrectiveDocument $command, WriteScope $scope): CorrectiveDocumentDTO
    {
        return $this->transactions->transaction(
            function () use ($command, $scope): CorrectiveDocumentDTO {
                $draft = $this->correctiveDocuments->draftForUpdate($scope, $command->id);
                $businessId = $draft->parties->businessId;
                $business = $this->businesses->findById($businessId, $scope->read)
                    ?? throw new BusinessNotFoundException($businessId);
                $issued = $this->correctiveDocuments->issue(
                    $scope,
                    $command->id,
                    $command->number,
                    $command->issueDate,
                    $command->correctionDate,
                    $business->invoicing->registerEntry,
                    $this->clock->now(),
                );
                $printable = $this->printData->buildCorrection(
                    $issued,
                    $business->invoicing,
                );
                $content = $this->renderer->render(
                    $printable,
                    $issued->language->value,
                );
                $path = $this->storage->store(
                    $scope->owner,
                    $command->id,
                    $content,
                );
                $stored = false;
                try {
                    $document = $this->documents->storePdf(
                        $command->id,
                        $scope,
                        StoredPdf::of($path, $content),
                    );
                    $stored = true;

                    return $document;
                } finally {
                    // As in IssueInvoiceHandler: a throw rolls the rows back, so the file goes too
                    if (!$stored) {
                        $this->storage->delete($path);
                    }
                }
            },
        );
    }
}
