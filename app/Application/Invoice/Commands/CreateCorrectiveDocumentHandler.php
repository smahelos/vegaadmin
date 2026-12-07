<?php

declare(strict_types=1);

namespace App\Application\Invoice\Commands;

use App\Application\Invoice\Services\CorrectiveDocumentPartiesAssembler;
use App\Domain\Invoice\Contracts\InvoiceDtoReadRepositoryInterface;
use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\Exceptions\InvoiceNotFoundException;
use App\Domain\Invoice\Services\CorrectiveDocumentService;
use App\Domain\Party\Contracts\BusinessReadRepositoryInterface;
use App\Domain\Party\Exceptions\BusinessNotFoundException;
use App\Domain\Party\Services\DocumentLogoService;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Database\Contracts\TransactionBoundaryInterface;

/**
 * The draft gets its own copy of the supplier logo: the invoice's, or the business's current one when the user
 * reloads the business.
 */
final class CreateCorrectiveDocumentHandler
{
    public function __construct(
        private readonly CorrectiveDocumentService $correctiveDocuments,
        private readonly InvoiceDtoReadRepositoryInterface $invoices,
        private readonly BusinessReadRepositoryInterface $businesses,
        private readonly CorrectiveDocumentPartiesAssembler $parties,
        private readonly DocumentLogoService $logos,
        private readonly TransactionBoundaryInterface $transactions,
    ) {}

    public function handle(CreateCorrectiveDocument $command, WriteScope $scope): CorrectiveDocumentDTO
    {
        $invoice = $this->invoices->findById($command->invoiceId, $scope->read)
            ?? throw new InvoiceNotFoundException('Invoice not accessible for user');
        $stored = $invoice->parties;
        $source = $stored->supplierLogo;
        if ($command->reloadBusiness) {
            $business = $this->businesses->findById($stored->businessId, $scope->read)
                ?? throw new BusinessNotFoundException($stored->businessId);
            $source = $business->logo;
        }

        return $this->logos->saveWithLogo(
            null,
            false,
            $source,
            null,
            fn (?string $logo): CorrectiveDocumentDTO => $this->transactions->transaction(
                function () use ($command, $scope, $stored, $logo): CorrectiveDocumentDTO {
                    $parties = $this->parties->assemble(
                        $scope->read,
                        $stored,
                        $command->customer,
                        $command->reloadBusiness,
                    );

                    return $this->correctiveDocuments->create(
                        $scope,
                        $command->invoiceId,
                        $command->reason,
                        $parties->withSupplierLogo($logo),
                        $command->basis,
                        $command->quantities,
                        $command->addedLines,
                    );
                },
            ),
        );
    }
}
