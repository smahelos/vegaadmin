# Party context

Status: maintained map of the code on `main`, last checked 2026-11-23. Start with [the system overview](OVERVIEW.md). The schema and the reasons are in [the design](../design/DESIGN_BUSINESSES_AND_CONTACTS.md), the behaviour in `docs/prd/PRD_BUSINESSES_AND_CONTACTS.md`, the tests of each acceptance criterion in [the verification map](../prd/VERIFICATION_BUSINESSES_AND_CONTACTS.md), the decision in `docs/adr/D-045-businesses-and-contacts.md`.

The user's businesses (their own identity on documents) and contacts (anyone they do business with), with their addresses and bank accounts, and the copies of both that invoices and received documents store. Supplier and customer are roles on a document, not entities. Composition root: `PartyServiceProvider`.

## Entities

| Entity | Table | Code |
|---|---|---|
| Business | `businesses` | `App\Models\Business`, `BusinessDTO`, `BusinessId`, ports `BusinessReadRepositoryInterface` and `BusinessWriteRepositoryInterface` (`EloquentBusinessRepository`) |
| Contact | `contacts` | `App\Models\Contact`, `ContactDTO`, `ContactId`, ports `ContactReadRepositoryInterface` and `ContactWriteRepositoryInterface` (`EloquentContactRepository`) |
| Address | `addresses`, one per business or contact | `Address`, inside `PartyProfile` |
| Bank account | `bank_accounts`, owned by a business or a contact (`AccountOwner`) | `BankAccountDTO`, `BankAccountId`, ports `BankAccountReadRepositoryInterface` and `BankAccountWriteRepositoryInterface` (`EloquentBankAccountRepository`); the account number itself is Payment's `BankAccount` |
| Document party | `supplier_*`, `customer_*` and `account_*` columns of `issued_documents` and `received_documents` | `DocumentParties`, `DocumentPartyDTO`, `DocumentAccountDTO`, `EloquentDocumentPartiesMapper` |

Businesses and contacts share the profile (`PartyProfile`, mapped once by `EloquentPartyProfileMapper`), the address, the bank accounts, the duplicate check (`DuplicateFinder`, `PartyRecords`), archiving instead of deleting, and the capacity limit. The user's default business is `users.default_business_id`; each business and contact has a default bank account.

## Use cases

Commands in `app/Application/Party/Commands/`, queries in `app/Application/Party/Queries/`. Frontend screens are Livewire components in `app/Livewire/Party/` on the `frontend.businesses.*` and `frontend.contacts.*` pages (`Frontend\BusinessController`, `Frontend\ContactController`); the admin uses `Admin\BusinessCrudController`, `Admin\ContactCrudController` and `Admin\BankAccountCrudController`.

| Use case | Frontend | Admin | Access | Limit, events |
|---|---|---|---|---|
| `CreateBusiness` | `BusinessForm` | `BusinessCrudController` | `business.create` with owner | business capacity; `BusinessCreated` |
| `UpdateBusiness` | `BusinessForm` | `BusinessCrudController` | `business.update` with owner | `BusinessUpdated` |
| `ArchiveBusiness`, `RestoreBusiness` | `BusinessDetail`, `BusinessList` (`ArchivesBusinesses`) | `BusinessCrudController` | `business.archive`, `business.restore` | restore: business capacity; `BusinessArchived`, `BusinessRestored` |
| `SetDefaultBusiness` | `BusinessDetail` | `BusinessCrudController` | `business.set_default` | `DefaultBusinessChanged` |
| `CreateContact` | `ContactForm` | `ContactCrudController` | `contact.create` with owner | contact capacity; `ContactCreated` |
| `UpdateContact` | `ContactForm` | `ContactCrudController` | `contact.update` with owner | `ContactUpdated` |
| `ArchiveContact`, `RestoreContact` | `ContactDetail`, `ContactList` (`ArchivesContacts`) | `ContactCrudController` | `contact.archive`, `contact.restore` | restore: contact capacity; `ContactArchived`, `ContactRestored` |
| Bank account create, update, archive, restore, set default (`CreateBankAccount`, …) | `BankAccounts` | `BankAccountCrudController` | `bank_account.update` | — |
| `GetBusiness`, `GetContact`, `…ForEdit` | the detail and form components | — | `*.view`, `*.update` | — |
| `ListBusinesses`, `ListContacts`, `ListLatestBusinesses`, `ListLatestContacts` | `BusinessList`, `ContactList`, `PartyListLatest` | Backpack's list operation, reading the model | `*.view` | — |
| `ListActiveBusinesses`, `FindDefaultBusiness` | `BusinessDetail`, `BusinessList` | the `BusinessArchive` component | `business.view` | — |
| `FindBusinessDuplicates`, `FindContactDuplicates` | `BusinessForm`, `ContactForm` (`ChecksPartyDuplicates`) | — | `*.view` | — |
| `ListBankAccounts`, `FindDefaultBankAccount`, `GetBankAccountForEdit` | `BankAccounts` | — | `bank_account.*` | — |
| `ListDocument*`, `GetDocument*`, `FindDefaultDocument*`, `FindDocumentContactDuplicates`: the parties a document form offers | `DocumentPartyPicker`, `SelectsDocumentParties` | — | any of `invoice.create`, `invoice.update`, `received_document.create` and `received_document.update` | — |

"With owner" is `Access::permissionWithOwner()`: an admin writing for an owner needs the owner's permission too (`rules/permissions.md`). Other contexts run these Commands as the owner: User's `Register` creates the first business with `CreateBusiness`; Invoice's `SaveInvoiceCustomerToContactsHandler` and `InvoicePartiesAssembler` create a contact with `CreateContact`.

Not a use case: `CompanyRegistryApplicationService` looks a Czech company up in ARES (`AresCompanyRegistry`) to prefill a form and stores nothing; `PartyLogoApplicationService` stores the logo files of businesses and contacts.

## Archiving and limits

- Businesses, contacts and bank accounts are archived (`archived_at`), never deleted. The handler sets the time and publishes the event (bank accounts publish none).
- Archiving the default business or the default bank account of an owner moves the default first: `ArchiveBusinessHandler` and `ArchiveBankAccountHandler` require an active replacement while other active records remain (`DefaultBusinessRequiredException`, `DefaultBankAccountRequiredException`) and clear the default when none remains; a changed default business also publishes `DefaultBusinessChanged`. The business detail and the business list confirm archiving in a dialog (component `archive-dialog`), which for the default business also asks for the new default (`ArchivesBusinesses`, component `party/archive-business-dialog`).
- Businesses and contacts are capacity limits ([USER.md](USER.md#entity-limits)): `CreateBusinessHandler`, `RestoreBusinessHandler`, `CreateContactHandler` and `RestoreContactHandler` call `EntityLimit::assertCanCreate()`. Archiving frees a place without a check. Bank accounts are not limited.
- An archived record stays on the documents that already name it and in their filters and analytics. New selections offer only active records: `ListActiveDocumentBusinesses`, `ListDocumentContacts` and `ListDocumentBankAccounts` (Party queries for document forms, used by `DocumentPartyPicker` and `SelectsDocumentParties`). Choosing an archived record that the document did not already have throws `ArchivedReferenceSelectedException`.

## Invoicing settings

A business has them: the VAT payer flag (`is_vat_payer`), the optional free-text register entry (`register_entry`), the default document language (`document_language`, the `Language` enum, named through `LanguageOptionsPresenter`), the default currency (`currency`, the `Currency` enum, named through `CurrencyOptionsPresenter`) and the QR payment switch (`is_qr_payment`). `BusinessDTO` and `BusinessWriteData` carry them as `InvoicingSettings`; they are not part of `PartyProfile`, so document parties never get them. Of these settings a contact has only the VAT payer flag, its own (`contacts.is_vat_payer`, `vatPayer` of `ContactDTO` and `ContactWriteData`), set in `ContactForm` and the admin form (`PartyFormFields::contact()`) and shown on the contact detail; a new contact is a non-payer, also one an invoice saves to contacts. It is the supplier's status that a received document's supplier flag is prefilled from (`docs/prd/PRD_RECEIVED_DOCUMENTS.md`, section 3.2). A draft reads the current VAT payer flag of its business: a non-payer's lines carry rate 0 and its PDF states no VAT ([INVOICE.md](INVOICE.md#pdf)). The document language and the currency prefill a new draft; issuing copies the VAT payer flag, the register entry and the QR payment switch to the document ([D-050](../adr/D-050-issued-documents.md), points 5 and 6).

| Step | Code |
|---|---|
| Validation, shared by the Livewire form and the admin request | `InvoicingSettingsInput` |
| Frontend form, the "Invoicing" card of `BusinessForm` | `InvoicingSettingsForm`, component `party/invoicing-fields` |
| Business detail | component `party/invoicing-profile` |
| Admin | `PartyFormFields::invoicing()`, `BusinessRequest::invoicing()`, the show columns of `BusinessCrudController` |
| Registration | `RegistrationForm` asks only the VAT payer flag; the document language is the registration language, the currency CZK and the QR payment on |

A business created in the form or the admin starts as a non-payer with the interface language as its document language, CZK as its currency and the QR payment on.

## Parties on documents

A document stores its own copy of both parties and the payment account; a later change of the business or contact never reaches it.

| Step | Code |
|---|---|
| The invoice form's party fields (frontend, guest) | `DocumentPartyPicker`, Blade components in `resources/views/components/party/` |
| The party fields of a Livewire document form (the received document form) | trait `App\Livewire\Party\SelectsDocumentParties`: the own business, a contact found by search or a one-off counterparty (`PartyDetailsForm $counterparty`) and a stored account of the contact or, when none is selected, an optional one-off account (`BankAccountForm $account`), saving the one-off counterparty to the contacts with the duplicate hint; the component reacts through `businessSelected()` and `contactSelected()` and renders `partiesView()` with `x-party.document-parties`. The counterparty and the one-off account show as a summary and are edited in a dialog (`editParty()`, `applyParty()` validates the group, `cancelParty()` restores it, `editFailedParty()` opens the group with an error after a failed save), rendered with `x-party.document-party-dialogs` outside the document's form. The invoice forms move to it with "Invoice forms" in step 23 of [TECH_DEBT](../TECH_DEBT.md), and `DocumentPartyPicker` goes then |
| Validation of the document party fields | `DocumentPartyInput` (rules shared with `PartyInput`) |
| Copying a business or contact into the document | `DocumentBusinessAssembler`, `DocumentCounterpartyAssembler`, called by `InvoicePartiesAssembler` and `ReceivedDocumentPartiesAssembler` |
| When the copy is refreshed | the business: on create, when the business changes and when the user reloads it; the customer: stored as entered (`InvoicePartiesAssembler`) |
| Storage | `EloquentDocumentPartiesMapper` (`supplier_*`, `customer_*`, `account_*`) |
| The supplier logo | `DocumentLogoService` copies the file for the document (invoice and received document create and update handlers) |
| Printing | `PartyPrintDTO`, built by `InvoicePrintDataBuilder`, printed by `resources/views/pdfs/templates/{default,minimal,modern}.blade.php` |

Short name, note and contact person are internal and never copied to a document.

## A new field of the party profile

The profile is written once for both entities, so a new field goes through every layer once:

- the `businesses` and `contacts` columns (a migration), the `App\Models\Business` and `App\Models\Contact` attributes, `EloquentPartyProfileMapper`, `PartyProfile`;
- the input: `PartyInput` (rules for the Livewire forms and the admin requests), `PartyDetailsForm` (Livewire), `PartyFormFields` (admin), the Blade components `resources/views/components/party/basic-fields.blade.php` and `resources/views/components/party/basic-profile.blade.php`; `basic-fields` also renders the business part of the registration form (`resources/views/livewire/user/registration-form.blade.php`), so a new field appears there too;
- `lang/*/parties.php` (`parties.fields.*`), `BusinessFactory`, `ContactFactory`, `DevelopmentDataSeeder`.

When documents should carry it too:

- the `supplier_*` and `customer_*` columns of `issued_documents` and `received_documents` (a migration), `App\Models\ReceivedDocument`, `EloquentDocumentPartiesMapper`, `DocumentPartyDTO`;
- `DocumentPartyInput`, the components `resources/views/components/party/document-contact-fields.blade.php` and `resources/views/components/party/document-profile.blade.php`, `resources/views/livewire/party/document-party-picker.blade.php`;
- `database/factories/DocumentParties.php`;
- printed: `PartyPrintDTO` and the three PDF templates, whose output is pinned by snapshot tests.

## Events

The Party command handlers publish `BusinessCreated`, `BusinessUpdated`, `BusinessArchived`, `BusinessRestored`, the same four for contacts, and `DefaultBusinessChanged`, through `EventPublisherInterface`. Analytics' `InvalidateOwnerDashboard` clears the owner's dashboard cache after the commit (`EventServiceProvider`). Bank account use cases publish nothing.
