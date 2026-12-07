<?php

declare(strict_types=1);

namespace App\Application\Invoice\Queries;

use App\Application\Invoice\DTO\IssueCorrectiveDocumentFormDTO;
use App\Domain\Invoice\Contracts\CorrectiveDocumentReadRepositoryInterface;
use App\Domain\Invoice\Exceptions\CorrectiveDocumentNotFoundException;
use App\Domain\Invoice\Exceptions\InvoiceIssuedException;
use App\Domain\Invoice\Services\CorrectiveDocumentService;
use App\Domain\Invoice\Services\InvoiceService;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Time\Contracts\ClockInterface;

final class GetIssueCorrectiveDocumentFormHandler
{
    public function __construct(
        private readonly CorrectiveDocumentReadRepositoryInterface $documents,
        private readonly CorrectiveDocumentService $correctiveDocuments,
        private readonly InvoiceService $invoiceService,
        private readonly ClockInterface $clock,
    ) {}

    public function handle(GetIssueCorrectiveDocumentForm $query, ReadScope $scope): IssueCorrectiveDocumentFormDTO
    {
        $draft = $this->documents->findById($query->id, $scope)
            ?? throw new CorrectiveDocumentNotFoundException('Corrective document not accessible for user');
        if ($draft->issue !== null) {
            throw new InvoiceIssuedException('An issued corrective document cannot be issued again');
        }
        $state = $this->correctiveDocuments->currentState($scope, $draft->invoiceId);
        $corrected = $state->applied($draft->lines);
        // An added line replaces what was cancelled, so the invoice is not taken back whole
        // An invoice an earlier correction cancelled is not cancelled by this one
        $cancelsInvoice = !$state->isCancelled() && $corrected->isCancelled();
        foreach ($draft->lines as $line) {
            if ($line->correctedLineId === null) {
                $cancelsInvoice = false;
            }
        }
        $today = $this->clock->today();

        return new IssueCorrectiveDocumentFormDTO(
            $this->invoiceService->nextNumber(
                $scope,
                (int) $today->format('Y'),
            ),
            $today,
            $draft->totalAmount,
            $cancelsInvoice,
            $draft->vatPayer,
        );
    }
}
