<?php

declare(strict_types=1);

namespace App\Livewire\Invoice;

use App\Application\Invoice\Commands\IssueCorrectiveDocument;
use App\Application\Invoice\DTO\IssueCorrectiveDocumentFormDTO;
use App\Application\Invoice\Presenters\InvoiceDetailPresenter;
use App\Application\Invoice\Queries\GetIssueCorrectiveDocumentForm;
use App\Domain\Invoice\Exceptions\CorrectionBeforeInvoiceException;
use App\Domain\Invoice\Exceptions\CorrectionBelowZeroException;
use App\Domain\Invoice\Exceptions\InvoiceIssuedException;
use App\Domain\Invoice\Exceptions\InvoiceNumberTakenException;
use App\Domain\Invoice\Exceptions\InvoiceNumberYearException;
use App\Domain\Invoice\ValueObjects\CorrectionDay;
use App\Domain\Invoice\ValueObjects\CorrectiveDocumentId;
use App\Domain\Invoice\ValueObjects\InvoiceNumber;
use App\Http\Requests\Invoice\InvoiceWriteDataInput;
use App\Livewire\Shared\ActsForUser;
use DateMalformedStringException;
use DateTimeImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\App;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The issue dialog of a draft corrective document on its detail page: the number, the issue date and the day of the
 * correction, with the difference and, for a payer, the delivery deadline (§ 42 odst. 5 ZDPH).
 */
final class IssueCorrectiveDocumentDialog extends Component
{
    use ActsForUser;

    #[Locked]
    public int $documentId;

    public bool $open = false;

    public string $number = '';

    public string $issueDate = '';

    public string $correctionDate = '';

    private InvoiceDetailPresenter $presenter;

    /** Livewire calls it through the container before every request of the component. */
    public function boot(InvoiceDetailPresenter $presenter): void
    {
        $this->presenter = $presenter;
    }

    public function mount(int $documentId): void
    {
        $this->documentId = $documentId;
    }

    public function show(): void
    {
        $this->requireAllowed(IssueCorrectiveDocument::class);
        $this->resetValidation();
        $form = $this->form();
        if ($form === null) {
            return;
        }
        $this->number = $form->number->value;
        $this->issueDate = $form->issueDate->format('Y-m-d');
        $this->correctionDate = '';
        $this->open = true;
    }

    public function close(): void
    {
        $this->requireAllowed(IssueCorrectiveDocument::class);
        $this->open = false;
    }

    public function issue(): void
    {
        $this->requireAllowed(IssueCorrectiveDocument::class);
        $this->validate();

        try {
            $this->runUseCase(
                new IssueCorrectiveDocument(
                    $this->userId(),
                    CorrectiveDocumentId::fromInt($this->documentId),
                    new InvoiceNumber($this->number),
                    new DateTimeImmutable($this->issueDate),
                    $this->correctionDate === '' ? null : new DateTimeImmutable($this->correctionDate),
                ),
            );
        } catch (InvoiceNumberYearException $e) {
            $this->addError(
                'number',
                __('corrective_documents.validation.number_year', ['suggestion' => $e->suggestion->value]),
            );

            return;
        } catch (InvoiceNumberTakenException $e) {
            $this->addError(
                'number',
                __('invoices.validation.number_taken', ['suggestion' => $e->suggestion?->value]),
            );

            return;
        } catch (CorrectionBeforeInvoiceException $e) {
            $this->addError(
                $e->ofCorrectionDay ? 'correctionDate' : 'issueDate',
                __(
                    'corrective_documents.validation.before_invoice',
                    ['date' => $this->presenter->date($e->invoiceDate, App::getLocale())],
                ),
            );

            return;
        } catch (InvoiceIssuedException) {
            $this->toDetail(
                'error',
                __('corrective_documents.messages.issued_locked'),
            );

            return;
        } catch (CorrectionBelowZeroException) {
            // A correction of the same invoice issued meanwhile took the quantity; the draft is fixed in its form
            $this->toDetail(
                'error',
                __('corrective_documents.validation.below_zero'),
            );

            return;
        }

        $this->toDetail(
            'success',
            __('corrective_documents.messages.issued'),
        );
    }

    public function render(): View
    {
        $form = null;
        $deadline = null;
        if ($this->open) {
            $form = $this->form();
        }
        if ($form !== null) {
            $deadline = $this->deadline($form);
        }

        return view(
            'livewire.invoice.issue-corrective-document-dialog',
            [
                'form' => $form,
                'deadline' => $deadline,
                'presenter' => $this->presenter,
                'locale' => App::getLocale(),
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'number' => InvoiceWriteDataInput::numberRules(),
            'issueDate' => 'required|date',
            'correctionDate' => 'nullable|date',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'number' => __('corrective_documents.fields.number'),
            'issueDate' => __('corrective_documents.fields.issue_date'),
            'correctionDate' => __('corrective_documents.fields.correction_date'),
        ];
    }

    /** Null after sending the user back to the detail, when the draft can no longer be issued as it is. */
    private function form(): ?IssueCorrectiveDocumentFormDTO
    {
        try {
            return $this->runUseCase(
                new GetIssueCorrectiveDocumentForm(
                    $this->userId(),
                    CorrectiveDocumentId::fromInt($this->documentId),
                ),
            );
        } catch (InvoiceIssuedException) {
            $this->toDetail(
                'error',
                __('corrective_documents.messages.issued_locked'),
            );
        } catch (CorrectionBelowZeroException) {
            // A correction of the same invoice issued meanwhile took the quantity; the draft is fixed in its form
            $this->toDetail(
                'error',
                __('corrective_documents.validation.below_zero'),
            );
        }

        return null;
    }

    /** A payer's deadline from the entered day of the correction, or the issue date while it is empty. */
    private function deadline(IssueCorrectiveDocumentFormDTO $form): ?DateTimeImmutable
    {
        if (!$form->vatPayer) {
            return null;
        }
        $day = $this->correctionDate === '' ? $this->issueDate : $this->correctionDate;
        try {
            $date = new DateTimeImmutable($day);
        } catch (DateMalformedStringException) {
            return null;
        }
        $correctionDay = new CorrectionDay($date);

        return $correctionDay->deliveryDeadline();
    }

    private function toDetail(string $kind, string $message): void
    {
        $session = session();
        $session->flash($kind, $message);
        $this->redirectRoute(
            'frontend.corrective-documents.show',
            ['locale' => App::getLocale(), 'document' => $this->documentId],
        );
    }
}
