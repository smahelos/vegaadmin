<?php

declare(strict_types=1);

namespace App\Domain\Invoice\Services;

use App\Domain\Invoice\Contracts\CorrectiveDocumentReadRepositoryInterface;
use App\Domain\Invoice\Contracts\CorrectiveDocumentWriteRepositoryInterface;
use App\Domain\Invoice\Contracts\InvoiceDtoReadRepositoryInterface;
use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\DTO\CorrectiveDocumentWriteData;
use App\Domain\Invoice\DTO\CorrectiveLineWriteData;
use App\Domain\Invoice\DTO\InvoiceDTO;
use App\Domain\Invoice\DTO\InvoiceIssue;
use App\Domain\Invoice\Exceptions\CorrectedLineNotFoundException;
use App\Domain\Invoice\Exceptions\CorrectionBeforeInvoiceException;
use App\Domain\Invoice\Exceptions\CorrectionBelowZeroException;
use App\Domain\Invoice\Exceptions\CorrectiveDocumentNotFoundException;
use App\Domain\Invoice\Exceptions\CurrentStateChangedException;
use App\Domain\Invoice\Exceptions\InvoiceIssuedException;
use App\Domain\Invoice\Exceptions\InvoiceNotFoundException;
use App\Domain\Invoice\Exceptions\InvoiceNotIssuedException;
use App\Domain\Invoice\Exceptions\InvoiceNumberTakenException;
use App\Domain\Invoice\Exceptions\InvoiceNumberYearException;
use App\Domain\Invoice\Exceptions\NonPayerVatRateException;
use App\Domain\Invoice\ValueObjects\CorrectiveDocumentId;
use App\Domain\Invoice\ValueObjects\InvoiceCurrentState;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\Invoice\ValueObjects\InvoiceNumber;
use App\Domain\Invoice\ValueObjects\InvoiceTotals;
use App\Domain\Party\DTO\DocumentParties;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use DateTimeImmutable;
use InvalidArgumentException;

/**
 * The life cycle of a corrective document (D-050, points 12–16): a draft of an issued invoice that states only
 * differences, issued from the same number series and never changed afterwards. Writing one locks the invoice
 * before anything else of the correction is read, so two corrections of one invoice cannot both take the same
 * quantity.
 */
final class CorrectiveDocumentService
{
    public function __construct(
        private readonly CorrectiveDocumentReadRepositoryInterface $correctiveDocumentReadRepository,
        private readonly CorrectiveDocumentWriteRepositoryInterface $correctiveDocumentWriteRepository,
        private readonly InvoiceDtoReadRepositoryInterface $invoiceReadRepository,
        private readonly InvoiceService $invoiceService,
    ) {}

    /**
     * The invoice's lines with all its issued corrections, which a new correction starts from.
     *
     * @throws InvoiceNotFoundException
     * @throws InvoiceNotIssuedException when the invoice is a draft
     */
    public function currentState(ReadScope $scope, InvoiceId $invoiceId): InvoiceCurrentState
    {
        $invoice = $this->invoiceReadRepository->findById($invoiceId, $scope)
            ?? throw new InvoiceNotFoundException('Invoice not accessible for user');

        return $this->stateOf(
            $scope,
            $this->issued($invoice),
        );
    }

    /**
     * @param  array<int, string>  $basis  The quantities of the current state the form read, by line id
     * @param  array<int, string>  $quantities  The new quantity of the changed lines of the current state, by line id
     * @param  list<CorrectiveLineWriteData>  $addedLines
     *
     * @throws InvoiceNotFoundException
     * @throws InvoiceNotIssuedException
     * @throws CorrectedLineNotFoundException
     * @throws CorrectionBelowZeroException
     * @throws CurrentStateChangedException
     * @throws NonPayerVatRateException
     */
    public function create(
        WriteScope $scope,
        InvoiceId $invoiceId,
        string $reason,
        DocumentParties $parties,
        array $basis,
        array $quantities,
        array $addedLines,
    ): CorrectiveDocumentDTO {
        $invoice = $this->lockedInvoice($scope, $invoiceId);
        $data = CorrectiveDocumentWriteData::forInvoice($invoice, $reason);
        $lines = $this->lines(
            $scope->read,
            $invoice,
            $parties,
            $basis,
            $quantities,
            $addedLines,
        );
        $totals = InvoiceTotals::forSupplier(
            $data->currency,
            $lines,
            $data->vatPayer,
        );

        return $this->correctiveDocumentWriteRepository->create(
            $scope,
            $data,
            $parties,
            $totals->total(),
            $lines,
        );
    }

    /**
     * Replaces the reason, the parties and the differences of a draft.
     *
     * @param  array<int, string>  $basis  The quantities of the current state the form read, by line id
     * @param  array<int, string>  $quantities  The new quantity of the changed lines of the current state, by line id
     * @param  list<CorrectiveLineWriteData>  $addedLines
     *
     * @throws CorrectiveDocumentNotFoundException
     * @throws InvoiceIssuedException
     * @throws CorrectedLineNotFoundException
     * @throws CorrectionBelowZeroException
     * @throws CurrentStateChangedException
     * @throws NonPayerVatRateException
     */
    public function update(
        WriteScope $scope,
        CorrectiveDocumentId $id,
        string $reason,
        DocumentParties $parties,
        array $basis,
        array $quantities,
        array $addedLines,
    ): CorrectiveDocumentDTO {
        $invoice = $this->lockedInvoiceOf($scope, $id);
        $this->lockedDraft($scope, $id);
        $data = CorrectiveDocumentWriteData::forInvoice($invoice, $reason);
        $lines = $this->lines(
            $scope->read,
            $invoice,
            $parties,
            $basis,
            $quantities,
            $addedLines,
        );
        $totals = InvoiceTotals::forSupplier(
            $data->currency,
            $lines,
            $data->vatPayer,
        );

        return $this->correctiveDocumentWriteRepository->update(
            $id,
            $scope,
            $data,
            $parties,
            $totals->total(),
            $lines,
        );
    }

    /**
     * Locks the draft's invoice first, like every write of a correction.
     *
     * @throws CorrectiveDocumentNotFoundException
     * @throws InvoiceIssuedException
     */
    public function draftForUpdate(WriteScope $scope, CorrectiveDocumentId $id): CorrectiveDocumentDTO
    {
        $this->lockedInvoiceOf($scope, $id);

        return $this->lockedDraft($scope, $id);
    }

    /**
     * Numbers the draft from the owner's one series and stores the VAT lines of the differences. The day of the
     * correction is the tax point date; empty, it is the issue date. Neither date precedes the invoice's issue date.
     * The register entry is the business's of this moment, the VAT payer flag the invoice's.
     *
     * @throws CorrectiveDocumentNotFoundException
     * @throws InvoiceIssuedException
     * @throws CorrectionBeforeInvoiceException
     * @throws CorrectionBelowZeroException when a correction issued meanwhile took the same quantity
     * @throws InvoiceNumberYearException
     * @throws InvoiceNumberTakenException
     */
    public function issue(
        WriteScope $scope,
        CorrectiveDocumentId $id,
        InvoiceNumber $number,
        DateTimeImmutable $date,
        ?DateTimeImmutable $correctionDate,
        ?string $registerEntry,
        DateTimeImmutable $now,
    ): CorrectiveDocumentDTO {
        $invoice = $this->lockedInvoiceOf($scope, $id);
        $draft = $this->lockedDraft($scope, $id);
        $this->assertNotBeforeInvoice(
            $invoice,
            $date,
            $correctionDate,
        );
        $state = $this->stateOf($scope->read, $invoice);
        $state->applied($draft->lines);
        $this->invoiceService->assertNumberOfYear(
            $scope->read,
            $number,
            $date,
        );
        $totals = InvoiceTotals::forSupplier(
            $draft->totalAmount->currency,
            $draft->items(),
            $draft->vatPayer,
        );
        $issue = new InvoiceIssue(
            number: $number,
            date: $date,
            taxPointDate: $correctionDate ?? $date,
            issuedAt: $now,
            issuedBy: $scope->owner,
            vatPayer: $draft->vatPayer,
            registerEntry: $registerEntry,
            // Taken over from the invoice like its VAT payer flag (D-050, point 16); the invoice is issued here
            qrPayment: $invoice->issue?->qrPayment === true,
        );

        try {
            return $this->correctiveDocumentWriteRepository->issue(
                $id,
                $scope,
                $issue,
                $draft->vatPayer ? $totals->vatLines : [],
            );
        } catch (InvoiceNumberTakenException) {
            throw new InvoiceNumberTakenException(
                $this->invoiceService->nextNumber($scope->read, $number->year()),
            );
        }
    }

    /**
     * @return CorrectiveDocumentDTO The deleted draft, whose supplier logo copy the caller removes
     *
     * @throws CorrectiveDocumentNotFoundException
     * @throws InvoiceIssuedException
     */
    public function deleteDraft(WriteScope $scope, CorrectiveDocumentId $id): CorrectiveDocumentDTO
    {
        $draft = $this->draftForUpdate($scope, $id);
        $this->correctiveDocumentWriteRepository->delete($id, $scope);

        return $draft;
    }

    /**
     * @throws CorrectiveDocumentNotFoundException
     * @throws InvoiceIssuedException
     */
    private function lockedDraft(WriteScope $scope, CorrectiveDocumentId $id): CorrectiveDocumentDTO
    {
        $document = $this->correctiveDocumentReadRepository->findByIdForUpdate($id, $scope)
            ?? throw new CorrectiveDocumentNotFoundException('Corrective document not accessible for user');
        if ($document->issue !== null) {
            throw new InvoiceIssuedException('An issued corrective document cannot be changed');
        }

        return $document;
    }

    /**
     * @param  array<int, string>  $basis
     * @param  array<int, string>  $quantities
     * @param  list<CorrectiveLineWriteData>  $addedLines
     * @return list<CorrectiveLineWriteData>
     *
     * @throws CorrectedLineNotFoundException
     * @throws CorrectionBelowZeroException
     * @throws CurrentStateChangedException
     * @throws InvalidArgumentException when the parties are of another business than the invoice's
     */
    private function lines(
        ReadScope $scope,
        InvoiceDTO $invoice,
        DocumentParties $parties,
        array $basis,
        array $quantities,
        array $addedLines,
    ): array {
        if (!$parties->businessId->equals($invoice->parties->businessId)) {
            throw new InvalidArgumentException('A corrective document keeps the business of its invoice');
        }
        foreach ($addedLines as $line) {
            if ($line->correctedLineId !== null) {
                throw new InvalidArgumentException('An added line refers to no line');
            }
        }
        $state = $this->stateOf($scope, $invoice);
        // Under the invoice's lock: quantities entered against an older state would undo the newer correction
        if (!$state->hasQuantities($basis)) {
            throw new CurrentStateChangedException;
        }

        return [
            ...$state->differences($quantities),
            ...$addedLines,
        ];
    }

    /**
     * The lock comes before any other read of the draft: a plain read of its lines would fix the transaction's
     * snapshot, which would then miss a correction of the same invoice issued while this one waited for the lock.
     *
     * @throws CorrectiveDocumentNotFoundException
     */
    private function lockedInvoiceOf(WriteScope $scope, CorrectiveDocumentId $id): InvoiceDTO
    {
        $invoiceId = $this->correctiveDocumentReadRepository->invoiceIdForUpdate($id, $scope)
            ?? throw new CorrectiveDocumentNotFoundException('Corrective document not accessible for user');

        return $this->lockedInvoice($scope, $invoiceId);
    }

    /**
     * @throws CorrectionBeforeInvoiceException
     * @throws InvoiceNotIssuedException
     */
    private function assertNotBeforeInvoice(
        InvoiceDTO $invoice,
        DateTimeImmutable $date,
        ?DateTimeImmutable $correctionDate,
    ): void {
        $invoiceDate = $invoice->issue?->date
            ?? throw new InvoiceNotIssuedException('Only an issued invoice can be corrected');
        $invoiceDay = $invoiceDate->format('Y-m-d');
        if ($date->format('Y-m-d') < $invoiceDay) {
            throw new CorrectionBeforeInvoiceException($invoiceDate, false);
        }
        if ($correctionDate !== null && $correctionDate->format('Y-m-d') < $invoiceDay) {
            throw new CorrectionBeforeInvoiceException($invoiceDate, true);
        }
    }

    /**
     * @throws InvoiceNotFoundException
     * @throws InvoiceNotIssuedException
     */
    private function lockedInvoice(WriteScope $scope, InvoiceId $invoiceId): InvoiceDTO
    {
        $invoice = $this->invoiceReadRepository->findByIdForUpdate($invoiceId, $scope)
            ?? throw new InvoiceNotFoundException('Invoice not accessible for user');

        return $this->issued($invoice);
    }

    /** @throws InvoiceNotIssuedException */
    private function issued(InvoiceDTO $invoice): InvoiceDTO
    {
        if ($invoice->issue === null) {
            throw new InvoiceNotIssuedException('Only an issued invoice can be corrected');
        }

        return $invoice;
    }

    private function stateOf(ReadScope $scope, InvoiceDTO $invoice): InvoiceCurrentState
    {
        return InvoiceCurrentState::of(
            $invoice,
            $this->correctiveDocumentReadRepository->listForInvoice($invoice->id, $scope),
        );
    }
}
