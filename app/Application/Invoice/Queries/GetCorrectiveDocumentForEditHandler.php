<?php

declare(strict_types=1);

namespace App\Application\Invoice\Queries;

use App\Application\Invoice\DTO\CorrectiveDocumentFormDTO;
use App\Domain\Invoice\Contracts\CorrectiveDocumentReadRepositoryInterface;
use App\Domain\Invoice\Contracts\InvoiceDtoReadRepositoryInterface;
use App\Domain\Invoice\Exceptions\CorrectiveDocumentNotFoundException;
use App\Domain\Invoice\Exceptions\InvoiceIssuedException;
use App\Domain\Invoice\Exceptions\InvoiceNotFoundException;
use App\Domain\Invoice\Services\CorrectiveDocumentService;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Tax\Contracts\TaxDtoReadRepositoryInterface;

final class GetCorrectiveDocumentForEditHandler
{
    public function __construct(
        private readonly CorrectiveDocumentReadRepositoryInterface $documents,
        private readonly InvoiceDtoReadRepositoryInterface $invoices,
        private readonly CorrectiveDocumentService $correctiveDocuments,
        private readonly TaxDtoReadRepositoryInterface $taxes,
    ) {}

    public function handle(GetCorrectiveDocumentForEdit $query, ReadScope $scope): CorrectiveDocumentFormDTO
    {
        $draft = $this->documents->findById($query->id, $scope)
            ?? throw new CorrectiveDocumentNotFoundException('Corrective document not accessible for user');
        if ($draft->issue !== null) {
            throw new InvoiceIssuedException('An issued corrective document cannot be changed');
        }
        $invoice = $this->invoices->findById($draft->invoiceId, $scope)
            ?? throw new InvoiceNotFoundException('Invoice not accessible for user');

        return new CorrectiveDocumentFormDTO(
            $invoice,
            $this->correctiveDocuments->currentState($scope, $draft->invoiceId),
            $draft,
            $this->taxes->getDphRatesForDropdown(),
        );
    }
}
