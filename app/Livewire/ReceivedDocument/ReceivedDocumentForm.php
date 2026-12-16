<?php

declare(strict_types=1);

namespace App\Livewire\ReceivedDocument;

use App\Application\ReceivedDocument\Commands\CreateReceivedDocument;
use App\Application\ReceivedDocument\Commands\UpdateReceivedDocument;
use App\Application\ReceivedDocument\DTO\ReceivedDocumentFormDTO;
use App\Application\ReceivedDocument\Queries\GetReceivedDocumentCreateForm;
use App\Application\ReceivedDocument\Queries\GetReceivedDocumentForEdit;
use App\Domain\Party\DTO\BusinessDTO;
use App\Domain\Party\DTO\ContactDTO;
use App\Domain\Party\Exceptions\ArchivedReferenceSelectedException;
use App\Domain\Party\Exceptions\ContactIdentityChangedException;
use App\Domain\Party\Exceptions\DuplicateCompanyNumberException;
use App\Domain\Party\ValueObjects\BankAccountId;
use App\Domain\Party\ValueObjects\BusinessId;
use App\Domain\Party\ValueObjects\ContactId;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\Enums\ReceivedDocumentType;
use App\Domain\ReceivedDocument\Exceptions\LinesDoNotMatchTotalException;
use App\Domain\ReceivedDocument\Exceptions\LinesDoNotMatchVatSummaryException;
use App\Domain\ReceivedDocument\Exceptions\ReceiptAboveLimitException;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentCategoryArchivedException;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentDuplicateException;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\Shared\File\DTO\IncomingFile;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\User\Enums\LimitedEntity;
use App\Domain\User\Exceptions\EntityLimitExceededException;
use App\Livewire\Party\SelectsDocumentParties;
use App\Livewire\ReceivedDocument\Forms\ReceivedDocumentDetailsForm;
use App\Livewire\Shared\ActsForUser;
use App\Livewire\Shared\ThrottlesCreation;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\App;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Creates or edits a received document: the type first, then the fields of the type, the parties and the attachments
 * (PRD_RECEIVED_DOCUMENTS 4.1). The form page runs its Query on every render, so the offered categories and rates are
 * never taken from the browser.
 */
final class ReceivedDocumentForm extends Component
{
    use ActsForUser;
    use SelectsDocumentParties;
    use ThrottlesCreation;
    use WithFileUploads;

    /** Attachments are PDF, JPG or PNG up to 10 MB each (PRD 4.5). */
    private const ATTACHMENT_RULES = [
        'file',
        'mimes:pdf,jpg,jpeg,png',
        'max:10240',
    ];

    #[Locked]
    public ?int $documentId = null;

    public ReceivedDocumentDetailsForm $details;

    /** @var list<TemporaryUploadedFile> */
    public array $uploads = [];

    /** @var list<TemporaryUploadedFile> the files of one choice or drop, added to */
    public array $newUploads = [];

    /** @var list<string> paths of stored attachments the user removed */
    public array $removedAttachments = [];

    public ?string $errorMessage = null;

    public ?string $limitMessage = null;

    public function mount(?int $documentId = null): void
    {
        if ($documentId === null) {
            $this->requireAllowed(GetReceivedDocumentCreateForm::class);
            $form = $this->form();
            $this->details->start(Currency::CZK, $form->taxRates[0] ?? '0');
            $this->startParties();

            return;
        }

        $this->requireAllowed(GetReceivedDocumentForEdit::class);
        $this->documentId = $documentId;
        $form = $this->form();
        $stored = $form->document;
        if ($stored !== null) {
            $this->details->fillFromDocument($stored);
            $this->startFromParties($stored->parties);
        }

        // A document stored without VAT gets the first row a new document starts with, for when VAT is switched on
        if ($this->details->vatLines === []) {
            $this->details->addVatLine($form->taxRates[0] ?? '0');
        }
    }

    /**
     * Livewire calls it after a property changed; the computed amounts follow the entered ones.
     */
    public function updated(string $property): void
    {
        if (
            preg_match(
                '/^details\.vatLines\.(\d+)\.(total|rate)$/',
                $property,
                $match,
            ) === 1
            && $this->details->isReceipt()
        ) {
            $this->details->computeReceiptVat((int) $match[1]);
        }

        if (str_starts_with($property, 'details.') && !str_starts_with($property, 'details.lines')) {
            $this->details->fillSingleLine();
        }
    }

    /**
     * Livewire calls it when a choice or drop of files is uploaded; a multiple upload replaces its property, so the
     * files are added to the ones chosen before.
     */
    public function updatedNewUploads(): void
    {
        $this->uploads = [...$this->uploads, ...$this->newUploads];
        $this->newUploads = [];
    }

    public function addVatLine(): void
    {
        $this->details->addVatLine('');
    }

    public function removeVatLine(int $index): void
    {
        $this->details->removeVatLine($index);
        $this->details->fillSingleLine();
    }

    public function addLine(): void
    {
        $this->details->addLine();
    }

    public function removeLine(int $index): void
    {
        $this->details->removeLine($index);
        $this->details->fillSingleLine();
    }

    public function removeUpload(int $index): void
    {
        unset($this->uploads[$index]);
        $this->uploads = array_values($this->uploads);
    }

    public function removeAttachment(string $path): void
    {
        $this->removedAttachments[] = $path;
    }

    public function save(): void
    {
        $creating = $this->documentId === null;
        $this->requireAllowed(
            $creating ? CreateReceivedDocument::class : UpdateReceivedDocument::class,
        );
        $this->errorMessage = null;
        $this->limitMessage = null;
        $form = $this->form();

        $this->details->prepare();
        $this->validateAll(
            fn (): array => $this->validate(
                [
                    'businessId' => ['required', 'integer'],
                    'contactId' => ['nullable', 'integer'],
                    'bankAccountId' => ['nullable', 'integer'],
                    'uploads' => ['array'],
                    'uploads.*' => self::ATTACHMENT_RULES,
                    'removedAttachments' => ['array'],
                    'removedAttachments.*' => ['string'],
                ],
                [],
                [
                    'businessId' => __('received_documents.fields.customer'),
                    'uploads.*' => __('received_documents.fields.attachments'),
                ],
            ),
            fn (): array => $this->details->validate(
                $this->details->inputRules(
                    $form->taxRates,
                    array_keys($form->categories + $form->storedCategories),
                ),
                [],
                $this->details->inputAttributes(),
            ),
            $this->validateParties(...),
        );

        if ($creating) {
            $this->errorMessage = $this->creationThrottled();
            if ($this->errorMessage !== null) {
                return;
            }
        }

        try {
            $data = new ReceivedDocumentWriteData(
                BusinessId::fromInt((int) $this->businessId),
                $this->contactId === null ? null : ContactId::fromInt($this->contactId),
                $this->bankAccountId === null ? null : BankAccountId::fromInt($this->bankAccountId),
                $this->counterpartyParty(),
                $this->oneOffAccount(),
                $this->details->document(),
                $this->details->reference === '' ? null : $this->details->reference,
                trim($this->details->note) === '' ? null : $this->details->note,
                $this->incomingUploads(),
                $this->removedAttachments,
                null,
                $this->contactId === null && $this->saveToContacts,
            );
            if ($creating) {
                $saved = $this->runUseCase(
                    new CreateReceivedDocument($this->userId(), $data),
                );
            } else {
                $saved = $this->runUseCase(
                    new UpdateReceivedDocument(
                        $this->userId(),
                        ReceivedDocumentId::fromInt((int) $this->documentId),
                        $data,
                    ),
                );
            }
        } catch (LinesDoNotMatchTotalException) {
            $this->addError(
                'details.lines',
                __('received_documents.validation.lines_do_not_match_total'),
            );

            return;
        } catch (LinesDoNotMatchVatSummaryException) {
            $this->addError(
                'details.lines',
                __(
                    'received_documents.validation.lines_do_not_match_vat_summary',
                ),
            );

            return;
        } catch (ReceiptAboveLimitException) {
            $field = $this->details->hasVat() ? 'details.vatLines' : 'details.total';
            $this->addError(
                $field,
                __('received_documents.validation.receipt_above_limit'),
            );

            return;
        } catch (ReceivedDocumentDuplicateException) {
            $this->addError(
                'details.number',
                __('received_documents.validation.duplicate'),
            );

            return;
        } catch (ReceivedDocumentCategoryArchivedException) {
            $this->addError(
                'details.lines',
                __('received_documents.categories.validation.archived'),
            );

            return;
        } catch (ContactIdentityChangedException) {
            $this->editParty('counterparty');
            $this->addError(
                'counterparty.companyNumber',
                __('parties.validation.contact_identity_changed'),
            );

            return;
        } catch (DuplicateCompanyNumberException) {
            $this->editParty('counterparty');
            $this->addError(
                'counterparty.companyNumber',
                __('parties.messages.duplicate_blocking'),
            );

            return;
        } catch (ArchivedReferenceSelectedException $e) {
            $field = $e->reference instanceof BankAccountId ? 'bankAccountId' : 'contactId';
            $this->addError(
                $field,
                __('parties.validation.reference_archived'),
            );

            return;
        } catch (EntityLimitExceededException $e) {
            $key = 'received_documents.messages.limit_exceeded';
            if ($e->entity === LimitedEntity::CONTACT) {
                $key = 'contacts.messages.limit_exceeded';
            }

            $this->limitMessage = __($key, ['limit' => $e->limit]);

            return;
        }

        $session = session();
        $session->flash(
            'success',
            __(
                $creating ? 'received_documents.messages.created' : 'received_documents.messages.updated',
            ),
        );
        $this->redirectRoute(
            'frontend.received-documents.show',
            [
                'locale' => App::getLocale(),
                'document' => $saved->id->value,
            ],
        );
    }

    public function render(): View
    {
        $form = $this->form();
        // An archived category is offered only on a line that has it, never on a new one (PRD_RECEIVED_DOCUMENTS 5)
        $archivedCategories = [];
        foreach (array_diff_key($form->storedCategories, $form->categories) as $id => $name) {
            $archivedCategories[$id] = $name . ' (' . __('parties.statuses.archived') . ')';
        }

        $types = [];
        foreach (ReceivedDocumentType::cases() as $type) {
            $types[$type->value] = __('received_documents.types.' . $type->value);
        }

        $attachments = [];
        foreach ($form->document->attachments ?? [] as $path) {
            if (
                !in_array(
                    $path,
                    $this->removedAttachments,
                    true,
                )
            ) {
                $attachments[$path] = basename($path);
            }
        }

        return view(
            'livewire.received-document.received-document-form',
            [
                'types' => $types,
                'currencies' => $this->currencyOptions(),
                'categories' => $form->categories,
                'archivedCategories' => $archivedCategories,
                'taxRates' => array_combine($form->taxRates, $form->taxRates),
                'attachments' => $attachments,
                'cancelHref' => $this->cancelHref(),
                ...$this->partiesView($form->document?->parties),
            ],
        );
    }

    protected function businessSelected(BusinessDTO $business): void
    {
        $this->details->customerVatPayer = $business->invoicing->vatPayer;
        if ($this->documentId === null) {
            $this->details->currency = $business->invoicing->currency->value;
        }

        $this->details->fillSingleLine();
    }

    protected function contactSelected(ContactDTO $contact): void
    {
        $this->details->supplierVatPayer = $contact->vatPayer;
        $this->details->fillSingleLine();
    }

    /**
     * Runs every check before it fails, so each field shows its error after one save.
     */
    private function validateAll(callable ...$checks): void
    {
        $errors = [];
        foreach ($checks as $check) {
            try {
                $check();
            } catch (ValidationException $e) {
                $errors += $e->errors();
            }
        }

        if ($errors !== []) {
            $this->editFailedParty(
                array_keys($errors),
            );

            throw ValidationException::withMessages($errors);
        }
    }

    private function form(): ReceivedDocumentFormDTO
    {
        if ($this->documentId === null) {
            return $this->runUseCase(
                new GetReceivedDocumentCreateForm($this->userId()),
            );
        }

        return $this->runUseCase(
            new GetReceivedDocumentForEdit(
                $this->userId(),
                ReceivedDocumentId::fromInt($this->documentId),
            ),
        );
    }

    /**
     * @return list<IncomingFile>
     */
    private function incomingUploads(): array
    {
        $files = [];
        foreach ($this->uploads as $upload) {
            $files[] = new IncomingFile(
                $upload->getClientOriginalName(),
                strtolower($upload->getClientOriginalExtension()),
                (string) $upload->getMimeType(),
                (int) $upload->getSize(),
                (string) $upload->getRealPath(),
            );
        }

        return $files;
    }

    private function cancelHref(): string
    {
        $locale = App::getLocale();
        if ($this->documentId === null) {
            return route('frontend.received-documents.index', ['locale' => $locale]);
        }

        return route('frontend.received-documents.show', ['locale' => $locale, 'document' => $this->documentId]);
    }
}
