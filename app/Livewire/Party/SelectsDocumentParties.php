<?php

declare(strict_types=1);

namespace App\Livewire\Party;

use App\Application\Party\Queries\FindDefaultDocumentBankAccount;
use App\Application\Party\Queries\FindDefaultDocumentBusiness;
use App\Application\Party\Queries\FindDocumentContactDuplicates;
use App\Application\Party\Queries\GetDocumentBusiness;
use App\Application\Party\Queries\GetDocumentContact;
use App\Application\Party\Queries\ListActiveDocumentBusinesses;
use App\Application\Party\Queries\ListDocumentBankAccounts;
use App\Application\Party\Queries\ListDocumentContacts;
use App\Application\Party\Services\CompanyRegistryApplicationService;
use App\Application\Shared\UseCase\Contracts\CommandInterface;
use App\Application\Shared\UseCase\Contracts\QueryInterface;
use App\Domain\Party\DTO\BankAccountDTO;
use App\Domain\Party\DTO\BusinessDTO;
use App\Domain\Party\DTO\ContactDTO;
use App\Domain\Party\DTO\DocumentAccountDTO;
use App\Domain\Party\DTO\DocumentParties;
use App\Domain\Party\DTO\DocumentPartyDTO;
use App\Domain\Party\DTO\DuplicatePartyDTO;
use App\Domain\Party\Exceptions\InvalidAddressException;
use App\Domain\Party\Exceptions\InvalidRegistrationNumberException;
use App\Domain\Party\ValueObjects\AccountOwner;
use App\Domain\Party\ValueObjects\BusinessId;
use App\Domain\Party\ValueObjects\ContactId;
use App\Domain\Shared\Pagination\DTO\PageRequest;
use App\Domain\User\ValueObjects\UserId;
use App\Http\Requests\Party\DocumentPartyInput;
use App\Livewire\Party\Forms\BankAccountForm;
use App\Livewire\Party\Forms\PartyDetailsForm;
use Livewire\Attributes\Locked;

/**
 * The parties of a Livewire document form: the user's own business, the counterparty picked from the contacts or
 * entered once (and then optionally saved to the contacts), and the counterparty's account, a stored account of the
 * contact or, when none is selected, a one-off account. The component renders it with `x-party.document-parties`; the
 * counterparty and the one-off account show as a summary and are edited in `x-party.document-party-dialogs`.
 */
trait SelectsDocumentParties
{
    use ProvidesPartyOptions;

    /** The field groups edited in a dialog. */
    private const PARTY_GROUPS = [
        'counterparty',
        'account',
    ];

    public ?int $businessId = null;

    public ?int $contactId = null;

    public ?int $bankAccountId = null;

    public string $contactQuery = '';

    public bool $saveToContacts = false;

    public PartyDetailsForm $counterparty;

    public BankAccountForm $account;

    public ?string $counterpartyRegisterMessage = null;

    /** The group whose dialog is open, one of PARTY_GROUPS. */
    #[Locked]
    public ?string $editingParty = null;

    /** @var array<string, string> the values of the edited group when its dialog opened, restored on cancel */
    #[Locked]
    public array $partySnapshot = [];

    abstract protected function userId(): UserId;

    /**
     * @template T
     *
     * @param  CommandInterface<T>|QueryInterface<T>  $useCase
     * @return T
     */
    abstract protected function runUseCase(CommandInterface|QueryInterface $useCase): mixed;

    abstract protected function requireAllowed(string $useCase): void;

    /** The document reacts to a newly selected business, e.g. by prefilling what depends on it. */
    abstract protected function businessSelected(BusinessDTO $business): void;

    /** The document reacts to a newly selected contact. */
    abstract protected function contactSelected(ContactDTO $contact): void;

    public function updatedBusinessId(): void
    {
        if ($this->businessId !== null) {
            $this->businessSelected(
                $this->business($this->businessId),
            );
        }
    }

    public function updatedCounterpartyCompanyNumber(): void
    {
        $this->counterparty->prefillRegistrationCountry();
    }

    public function selectContact(int $contactId): void
    {
        $this->requireAllowed(GetDocumentContact::class);
        $contact = $this->contact($contactId);
        if ($contact->isArchived()) {
            $this->addError(
                'contactId',
                __('parties.validation.reference_archived'),
            );

            return;
        }

        $this->useContact($contact);
        $this->counterparty->fillFromProfile($contact->profile);
        $this->bankAccountId = $this->defaultAccountId(
            AccountOwner::contact($contact->id),
        );
        $this->contactSelected($contact);
    }

    /**
     * Links the entered counterparty to an existing contact without overwriting what was entered.
     */
    public function linkContact(int $contactId): void
    {
        $this->requireAllowed(GetDocumentContact::class);
        $this->useContact(
            $this->contact($contactId),
        );
    }

    public function clearContact(): void
    {
        $this->contactId = null;
        $this->bankAccountId = null;
    }

    public function editParty(string $group): void
    {
        if (
            !in_array(
                $group,
                self::PARTY_GROUPS,
                true,
            )
        ) {
            return;
        }

        $form = $this->partyForm($group);
        $this->partySnapshot = $form->all();
        $this->editingParty = $group;
    }

    /**
     * Closes the dialog when its fields are valid; the errors stay in the open dialog otherwise.
     */
    public function applyParty(): void
    {
        if ($this->editingParty === 'counterparty') {
            $this->counterparty->validate();
        }

        if ($this->editingParty === 'account') {
            $this->validateOneOffAccount();
        }

        $this->closeParty();
    }

    public function cancelParty(): void
    {
        if ($this->editingParty !== null) {
            $form = $this->partyForm($this->editingParty);
            $form->fill($this->partySnapshot);
            $form->resetErrorBag();
        }

        $this->closeParty();
    }

    public function lookUpCounterparty(CompanyRegistryApplicationService $registry): void
    {
        $filled = $this->counterparty->lookUpInRegister($registry);
        $this->counterpartyRegisterMessage = $filled ? __('parties.messages.register_filled') : null;
    }

    /**
     * A new document starts with the default business.
     */
    protected function startParties(): void
    {
        $this->counterparty->country = 'CZ';
        $business = $this->runUseCase(
            new FindDefaultDocumentBusiness(
                $this->userId(),
            ),
        );
        if ($business !== null) {
            $this->businessId = $business->value;
            $this->updatedBusinessId();
        }
    }

    /**
     * A stored received document, whose counterparty is the supplier.
     */
    protected function startFromParties(DocumentParties $stored): void
    {
        $this->businessId = $stored->businessId->value;
        $this->contactId = $stored->contactId?->value;
        $this->bankAccountId = $stored->bankAccountId?->value;
        $this->counterparty->fillFromProfile($stored->supplier->toProfile());
        $account = $stored->account;
        if ($stored->bankAccountId === null && $account !== null) {
            $number = $account->account;
            $this->account->iban = $number->iban;
            $this->account->number = $number->number ?? '';
            $this->account->bankCode = $number->bankCode ?? '';
            $this->account->country = $number->country->value;
            $this->account->swift = $number->swift ?? '';
            $this->account->bankName = $account->bankName ?? '';
        }
    }

    /**
     * Validates the counterparty and a one-off account.
     */
    protected function validateParties(): void
    {
        $this->counterparty->validate();
        $this->validateOneOffAccount();
    }

    /**
     * Opens the dialog of the first group with an error among the given fields, so a failed save shows where to fix.
     *
     * @param  list<string>  $fields
     */
    protected function editFailedParty(array $fields): void
    {
        foreach (self::PARTY_GROUPS as $group) {
            foreach ($fields as $field) {
                if (str_starts_with($field, $group . '.')) {
                    $this->editParty($group);

                    return;
                }
            }
        }
    }

    private function validateOneOffAccount(): void
    {
        if ($this->bankAccountId === null && $this->account->isFilled()) {
            // A one-off account has no label of its own
            $rules = $this->account->rules();
            unset($rules['label']);
            $this->account->validate($rules);
        }
    }

    /**
     * Call after validateParties(): the counterparty as entered.
     */
    protected function counterpartyParty(): DocumentPartyDTO
    {
        return DocumentPartyDTO::fromProfile(
            $this->counterparty->profile(),
        );
    }

    /**
     * Call after validateParties(): the account entered when no account of the contact is selected. A contact saved
     * from a one-off supplier has no account, so the document keeps the one entered with it.
     */
    protected function oneOffAccount(): ?DocumentAccountDTO
    {
        if ($this->bankAccountId !== null) {
            return null;
        }

        return DocumentPartyInput::account(
            $this->prefixed('account_', $this->account->input()),
        );
    }

    /**
     * What `x-party.document-parties` shows.
     *
     * @param  ?DocumentParties  $stored  the parties of the stored document, which keep an archived business or account
     * @return array<string, mixed>
     */
    protected function partiesView(?DocumentParties $stored): array
    {
        $business = $this->businessId === null ? null : $this->business($this->businessId);
        $businessProfile = $business?->profile;
        // The document keeps its stored customer while the same business stays selected, so it shows that one
        if ($business !== null && $stored?->businessId->equals($business->id) === true) {
            $businessProfile = $stored->customer->toProfile();
        }

        $contact = $this->contactId === null ? null : $this->contact($this->contactId);
        $accounts = [];
        if ($contact !== null) {
            $accounts = $this->runUseCase(
                new ListDocumentBankAccounts(
                    $this->userId(),
                    AccountOwner::contact($contact->id),
                ),
            );
        }

        return [
            'countries' => $this->countryOptions(),
            'banks' => $this->bankOptions($this->account->country),
            'businesses' => $this->businessOptions($business),
            'businessProfile' => $businessProfile,
            'contact' => $contact,
            'contactHint' => $this->contactHint($contact, $stored),
            'contactSearched' => $this->searchTerm() !== null,
            'contactResults' => $this->contactResults(),
            'existingContact' => $this->existingContact(),
            'accounts' => $this->accountOptions($accounts, $stored),
        ];
    }

    /**
     * The stored snapshot of the same contact is corrected on the document; another contact is stored as the form shows it.
     */
    private function contactHint(?ContactDTO $contact, ?DocumentParties $stored): ?string
    {
        if ($contact === null) {
            return null;
        }

        if ($stored?->contactId?->equals($contact->id) === true) {
            return __('parties.hints.document_contact_correction');
        }

        return __('parties.hints.document_contact_loaded');
    }

    private function partyForm(string $group): PartyDetailsForm|BankAccountForm
    {
        return $group === 'account' ? $this->account : $this->counterparty;
    }

    private function closeParty(): void
    {
        $this->editingParty = null;
        $this->partySnapshot = [];
        $this->counterpartyRegisterMessage = null;
    }

    private function business(int $id): BusinessDTO
    {
        return $this->runUseCase(
            new GetDocumentBusiness(
                $this->userId(),
                BusinessId::fromInt($id),
            ),
        );
    }

    private function contact(int $id): ContactDTO
    {
        return $this->runUseCase(
            new GetDocumentContact(
                $this->userId(),
                ContactId::fromInt($id),
            ),
        );
    }

    private function useContact(ContactDTO $contact): void
    {
        $this->contactId = $contact->id->value;
        $this->contactQuery = '';
        $this->saveToContacts = false;
        $this->resetErrorBag('contactId');
    }

    private function defaultAccountId(AccountOwner $owner): ?int
    {
        $account = $this->runUseCase(
            new FindDefaultDocumentBankAccount(
                $this->userId(),
                $owner,
            ),
        );

        return $account?->value;
    }

    /**
     * The active businesses, and the selected one even when archived since.
     *
     * @return array<int, string>
     */
    private function businessOptions(?BusinessDTO $selected): array
    {
        $active = $this->runUseCase(
            new ListActiveDocumentBusinesses(
                $this->userId(),
            ),
        );
        $options = [];
        foreach ($active as $business) {
            $options[$business->id->value] = $business->profile->name;
        }

        if ($selected !== null && $selected->isArchived()) {
            $options[$selected->id->value] = $selected->profile->name . ' (' . __('parties.statuses.archived') . ')';
        }

        return $options;
    }

    /**
     * The active accounts of the contact, and the stored one even when archived since.
     *
     * @param  list<BankAccountDTO>  $accounts
     * @return array<int, string>
     */
    private function accountOptions(array $accounts, ?DocumentParties $stored): array
    {
        $storedId = $stored?->bankAccountId;
        $options = [];
        foreach ($accounts as $account) {
            $isStored = $storedId !== null && $account->id->equals($storedId);
            if ($account->isArchived() && !$isStored) {
                continue;
            }

            $label = $account->label ?? $account->account->formattedIban();
            $options[$account->id->value] = $account->isArchived() ? $label . ' (' . __('parties.statuses.archived') . ')' : $label;
        }

        return $options;
    }

    /**
     * @return list<ContactDTO>
     */
    private function contactResults(): array
    {
        $term = $this->searchTerm();
        if ($term === null) {
            return [];
        }

        $results = $this->runUseCase(
            new ListDocumentContacts(
                $this->userId(),
                $term,
                null,
                new PageRequest(1, 8),
            ),
        );

        return $results->items();
    }

    /**
     * The contact search starts with the second character.
     */
    private function searchTerm(): ?string
    {
        $term = trim($this->contactQuery);

        return mb_strlen($term) < 2 ? null : $term;
    }

    /**
     * A contact with the company number of the counterparty about to be saved to the contacts, which the user links
     * instead of creating a duplicate.
     */
    private function existingContact(): ?DuplicatePartyDTO
    {
        if (
            !$this->saveToContacts
            || $this->contactId !== null
            || trim($this->counterparty->companyNumber) === ''
        ) {
            return null;
        }

        try {
            $party = DocumentPartyInput::party(
                $this->prefixed('counterparty_', $this->counterparty->input()),
                'counterparty',
            );
            $profile = $party->toProfile();
        } catch (InvalidRegistrationNumberException|InvalidAddressException) {
            return null;
        }

        $duplicates = $this->runUseCase(
            new FindDocumentContactDuplicates(
                $this->userId(),
                $profile,
            ),
        );
        foreach ($duplicates as $duplicate) {
            if ($duplicate->reason->isBlocking()) {
                return $duplicate;
            }
        }

        return null;
    }

    /**
     * @param  array<string, string>  $input
     * @return array<string, string>
     */
    private function prefixed(string $prefix, array $input): array
    {
        $prefixed = [];
        foreach ($input as $field => $value) {
            $prefixed[$prefix . $field] = $value;
        }

        return $prefixed;
    }
}
