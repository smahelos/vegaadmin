# ReceivedDocument context

Status: maintained map of the code on `main`, last checked 2026-12-16. Start with [the system overview](OVERVIEW.md). The parties a received document stores are described in [PARTY.md](PARTY.md#parties-on-documents), the entity limit in [USER.md](USER.md#entity-limits), money in `rules/domain.md`. The model follows [the technical design](../design/DESIGN_RECEIVED_DOCUMENTS.md); the statistics are the last branch of step 13 in [TECH_DEBT](../TECH_DEBT.md#step-13-received-documents).

The documents the user receives and pays, of three types (`ReceivedDocumentType`): a received invoice, a receipt and an other expense, each with a supplier, the own business, lines in the user's categories and attachments. The interface calls them "Výdaje" (`received_documents.entity.*`), as [D-051](../adr/D-051-received-documents.md) decides. The frontend creates, edits, lists, shows and deletes the owner's documents, downloads their attachments and manages the user's categories; the admin only lists and shows them; the dashboard chart (Analytics) sums them. Composition root: `ReceivedDocumentServiceProvider`.

## Entities

| Entity | Table | Code |
|---|---|---|
| Received document | `received_documents`, owned by a user; the type, the parties, the account, the dates, both VAT payer flags and the `total` stored on the row | `App\Models\ReceivedDocument`, `ReceivedDocumentDTO` (the parties, the reference, the note, the attachments and the document of its type, which the mapper builds from the row, its lines and its VAT lines), `ReceivedDocumentId`, `ReceivedDocumentWriteData`; ports `ReceivedDocumentReadRepositoryInterface` and `ReceivedDocumentWriteRepositoryInterface` (`EloquentReceivedDocumentRepository`, mapper `EloquentReceivedDocumentMapper`) |
| Received document category | `received_document_categories`, owned by a user, `archived_at`; the name is unique per user, archived categories included | `App\Models\ReceivedDocumentCategory`, `ReceivedDocumentCategoryDTO`, `ReceivedDocumentCategoryId`, `ReceivedDocumentCategoryWriteData`; ports `ReceivedDocumentCategoryReadRepositoryInterface` and `ReceivedDocumentCategoryWriteRepositoryInterface` (`EloquentReceivedDocumentCategoryRepository`, mapper `EloquentReceivedDocumentCategoryMapper`) |
| Line | `received_document_lines`: description, category (`restrictOnDelete`), small-asset flag, `rate` (`NULL` without VAT) and `amount` | `App\Models\ReceivedDocumentLine`, `ReceivedDocumentLine` |
| VAT summary | `received_vat_lines`: one row per rate with `base` and `vat`, only on a document with VAT | `App\Models\ReceivedVatLine`, `VatLine` (`App\Domain\Shared\Tax\ValueObjects`, shared with issued documents) |

Types: `ReceivedDocumentWriteData::$document` is one of the value objects `ReceivedInvoice`, `Receipt` or `OtherExpense` (`app/Domain/ReceivedDocument/ValueObjects/`), and the type follows from the class. A received invoice and a receipt hold a `ReceivedTaxDocument`: the number, the issue date, the DUZP (`tax_point_date`) and both flags, built `withVat()` (both payers: the date of receipt and a VAT summary whose bases the line amounts of each rate add up to, otherwise `LinesDoNotMatchVatSummaryException`) or `withoutVat()` (no rate on a line, the line amounts add up to the total, otherwise `LinesDoNotMatchTotalException`). A received invoice adds the due date; a receipt refuses a CZK total above 10 000 Kč (`ReceiptAboveLimitException`). An other expense has only its `expense_date`, the total and lines without a rate. Every amount is `Money` in the document's currency and none is negative (`NegativeAmountException`); a line amount, a VAT and a rate have at most two decimal places, as their columns hold them (`ReceivedDocumentLine::assertStorable()`).

MySQL enforces the columns of each type with the CHECK constraints `received_documents_*` and the duplicate check with the unique key `(user_id, supplier_company_number, number)`, which `EloquentReceivedDocumentRepository::create()` turns into `ReceivedDocumentDuplicateException`; a supplier without a company number and an other expense are not checked. `ReceivedDocumentNotFoundException` answers 404 (`ExceptionHandling`). A line refers to a category through a plain foreign key; the handler keeps it on the owner's categories.

## Use cases

Commands in `app/Application/ReceivedDocument/Commands/`, Queries in `Queries/`. The frontend pages are `ReceivedDocumentController` (`frontend.received-documents.index`, `.create`, `.show` and `.edit`, "Výdaje" in the main navigation) with the Livewire components `ReceivedDocumentList`, `ReceivedDocumentForm` and `ReceivedDocumentDetail`; `ReceivedDocumentPresenter` formats their amounts and dates. The admin screen is `Admin\ReceivedDocumentCrudController` (`received-document` CRUD route in `routes/backpack/custom.php`) with the list and show operations only.

| Use case | Where | Access | Limit, rate limit |
|---|---|---|---|
| `CreateReceivedDocument` | frontend `ReceivedDocumentForm::save()` (and `DevelopmentDataSeeder`) | `received_document.create`, the owner only | received documents (monthly quota); a one-off supplier saved to the contacts also counts against the contacts; the component's `ThrottlesCreation` |
| `UpdateReceivedDocument` | frontend `ReceivedDocumentForm::save()` on `frontend.received-documents.edit`; the type can change | `received_document.update`, the owner only | — |
| `GetReceivedDocumentCreateForm`, `GetReceivedDocumentForEdit` | the form: `ReceivedDocumentFormDTO` with the owner's active categories, the Czech VAT rates of the `taxes` reference data and, for edit, the stored document with the categories its lines keep and the rates of its VAT summary (`Support/ReceivedDocumentForms`); `ReceivedDocumentController::edit` runs the edit Query first (Detail pages in [OVERVIEW.md](OVERVIEW.md)) | `received_document.create` or `received_document.update`, the owner only | — |
| `ListReceivedDocuments` | frontend `ReceivedDocumentList`: ten documents a page (`ReceivedDocumentSearch`) with the date (the DUZP or the expense date), supplier, type, number and total; sorted by the date, newest first, or by the supplier (`ReceivedDocumentSort`, `COALESCE(tax_point_date, expense_date)` in `EloquentReceivedDocumentRepository::search()`), never by the total, whose currencies differ; a type filter | `received_document.view`, the owner only | — |
| `GetReceivedDocument` | frontend `ReceivedDocumentController::show` and `ReceivedDocumentDetail`: returns `DetailReceivedDocumentDTO`, the document with the names of the categories of its lines; the detail shows the dates, flags, parties, account, VAT summary, lines and attachment links | `received_document.view`, the owner only | — |
| `DeleteReceivedDocument` | frontend `ReceivedDocumentDetail::delete()`, after the confirmation in `x-dialog` with the retention warning (`received_documents.messages.confirm_delete`) | `received_document.delete`, the owner only | — |
| list, show (admin) | Backpack's list and show operations, reading the model: the list shows the type, number, supplier, date and total with an owner and a type filter, the detail adds the dates, flags, VAT summary, lines with their categories and the attachments | `received_document.view` | — |
| `GetAnyReceivedDocumentAttachment` | `downloadAttachment` (`admin.received-documents.attachments.download`) | `received_document.view`, any owner | — |
| `GetReceivedDocumentAttachment` | frontend `ReceivedDocumentAttachmentController` (`frontend.received-documents.attachments.download`) | `received_document.view`, own document | — |

`received_document.create`, `received_document.update` and `received_document.delete` exist on the `web` guard only, held by every frontend role; `received_document.view` is on both guards. `CreateReceivedDocumentHandler` calls `EntityLimit::assertCanCreate()` for `LimitedEntity::RECEIVED_DOCUMENT`; a received document is a monthly quota, so deleting one gives its place back (D-047). The three Commands store or delete files outside the database, so they implement `CallsOutsideDatabaseInterface` and open their own transaction.

## Categories

The user's categories, managed in the frontend only (PRD section 5); the admin has no screen of them. Commands and the Query run through the gate as the owner with the `received_document_category.*` permissions on the `web` guard, which every frontend role holds; categories have no entity limit.

| Use case | Access | What it does |
|---|---|---|
| `ListReceivedDocumentCategories` | `received_document_category.view` | a page (`PageRequest`, `PaginatedResult`) of the owner's active or archived categories, by name in the direction the screen asks (`ascending`) |
| `CreateReceivedDocumentCategory` | `received_document_category.create` | refuses a name another category of the owner has (`ReceivedDocumentCategoryNameTakenException`, with whether that one is archived) |
| `UpdateReceivedDocumentCategory` | `received_document_category.update` | renames; the same name check |
| `RemoveReceivedDocumentCategory` | `received_document_category.delete` | deletes a category no line of a received document uses, archives a used one; returns `ReceivedDocumentCategoryRemoval` |
| `RestoreReceivedDocumentCategory` | `received_document_category.restore` | clears `archived_at` |
| `CreateDefaultReceivedDocumentCategories` | `received_document_category.create` | the default set from `received_documents.categories.defaults.*` in the current locale, skipping names the owner has |

The name checks and the removal lock the owner's `users` row; names are compared by the column's collation (`utf8mb4_unicode_ci`), so case and accents do not tell two names apart. `OwnedReceivedDocumentCategories` (`Support/`) finds a category through the scope and holds the name check. `RegisterHandler` runs the default set for every registered account, `CreateUserHandler` for an account created in the admin with a plan role, `DevelopmentDataSeeder` for its frontend accounts. The screen is `App\Livewire\ReceivedDocument\ReceivedDocumentCategories` on `frontend.received-document-categories.index` (`ReceivedDocumentCategoryController`), linked from the user menu; it lists ten categories a page in a table sortable by name (`Sorts`) with an Active/Archived switch (`showArchived()`, as in `ProductList`), and removing asks for a confirmation in `x-dialog`.

## Creating a received document

| Step | Code |
|---|---|
| Handler | `CreateReceivedDocumentHandler`; a contact or a category of another owner is refused with `ContactNotFoundException` or `ReceivedDocumentCategoryNotFoundException`, an archived category with `ReceivedDocumentCategoryArchivedException`; the category of every line is checked in the transaction under the owner's lock (`OwnedReceivedDocumentCategories`), which removing a category takes too |
| Parties | `ReceivedDocumentPartiesAssembler`: the own business becomes the customer, the contact or the one-off supplier the supplier, stored as the form shows it (`copyContact` false, as on invoices); the account is a bank account of that contact or, when none is selected, one-off `account_*` fields ([PARTY.md](PARTY.md#parties-on-documents)) |
| Files | `ReceivedDocumentAttachments` stores the new attachments through `ReceivedDocumentAttachmentStorageInterface` before the transaction; the handler deletes the removed ones after the commit, the new ones when the save fails; `DocumentLogoService` copies the supplier logo of the contact or the uploaded one |
| Storage | `EloquentReceivedDocumentRepository` writes the row, the lines and the VAT summary through `EloquentReceivedDocumentMapper`; the owner comes from the scope, never from the data |

With `ReceivedDocumentWriteData::$saveSupplierToContacts` and no contact, the assembler runs `CreateContact` as the owner in the same transaction (the contact's VAT payer flag is the document's supplier flag) and links the document to it.

A received document is the opposite of an invoice: the user's business is the customer and the counterparty the supplier.

## The form

`ReceivedDocumentForm` creates and edits: a document form is one Livewire component with form objects (`rules/frontend.md`). The type is chosen first and the component shows only the fields of that type.

- `ReceivedDocumentDetailsForm` (`app/Livewire/ReceivedDocument/Forms/`) holds the type, the number, the dates, both flags, the VAT summary or the total, the lines and the note. `inputRules()` requires the fields of the type and leaves out the others (`exclude`); amounts follow `AmountRule` (`app/Http/Requests/Rules/`), rates the offered ones, categories the offered ones. `document()` builds `ReceivedInvoice`, `Receipt` or `OtherExpense`; the Domain checks the sums, and the component turns their exceptions into errors at the fields (`details.lines`, `details.number`, `details.total`). All groups of fields are validated before one fails, so a save shows every error.
- Prefill: the customer's flag and, on create, the currency from the selected business; the supplier's flag from the selected contact; while there is one line, it follows the whole document (`fillSingleLine()`). On a receipt with VAT the user enters the total of a rate and `computeReceiptVat()` computes the base and VAT (`VatLine::fromReceiptTotal()`, § 37 písm. b, rounded once half up); the user may overwrite them.
- The parties come from the Party trait `SelectsDocumentParties` ([PARTY.md](PARTY.md#parties-on-documents)), rendered with `x-party.document-parties` and `x-party.document-party-dialogs`.
- The type is chosen with tabs on the top edge of the document card (`x-tabs`); a new document starts as a received invoice. A document without VAT enters its total in the document card.
- Attachments are Livewire temporary uploads, validated as PDF, JPG or PNG up to 10 MB each and handed to the Command as `IncomingFile`; a stored attachment the user removes is deleted after the save.

## Updating a received document

`UpdateReceivedDocumentHandler` stores the new attachments and logo first, then locks the owner and reads the document with `findByIdForUpdate()` inside its transaction, so the attachments and the logo copy it replaces come from the row it overwrites and two interleaved updates never delete each other's files. A category archived since stays on at most as many lines as the stored document gave it, and the form offers it only on a line that has it; any other category must be active. The document keeps its logo copy while the same contact stays; another contact brings its logo, a one-off supplier none. After the commit it deletes the removed attachments and the replaced logo; a failed save deletes only its own new files. `EloquentReceivedDocumentRepository::update()` rewrites the row, the lines and the VAT summary.

## Attachments

PDF, JPG or PNG up to 10 MB (validated by the form), stored by `PrivateReceivedDocumentAttachmentStorage` on the private `documents` disk, the disk of the issued PDFs, as `{owner}/received-documents/{uuid}.{pdf|jpg|png}`; the extension comes from the detected MIME type. The stored path list is the `attachments` column; the original file name is not kept. The storage deletes only paths of that shape, so nothing it is handed can delete an issued PDF. Both download Queries look the file name up among the document's stored attachments (`ReceivedDocumentAttachments::read()`), so another owner's document or a name the document does not list is a 404, and `AttachmentDownload` (`app/Http/Support`) always sends the file as a download with `nosniff`. The admin detail lists each attachment as a link (column type `attachments`).

## Deleting a received document

`DeleteReceivedDocumentHandler` locks and deletes the row in its transaction and after the commit deletes the attachments (`ReceivedDocumentAttachments::delete()`) and the copy of the supplier logo (`DocumentLogoStorageInterface`); a rolled-back delete keeps the files. A deleted received document cannot be restored. Its lines and VAT summary go with it (`cascadeOnDelete`); nothing else in Billex refers to a received document, so no foreign key refuses the delete. The frontend detail asks for the confirmation with the retention warning of § 35 ZDPH (D-051, point 10) and redirects to the list with a flash message.

## Received documents in statistics and limits

- The dashboard chart "revenue and expenses" sums `received_documents.total` by the month of `COALESCE(tax_point_date, expense_date)` through Analytics' `GetRevenueExpenses` (`EloquentApiStatisticsRepository::expenses()`); amounts in different currencies are added together ("Dashboard statistics sum amounts across currencies" in [TECH_DEBT](../TECH_DEBT.md)).
- `EloquentLimitedEntityCounter` counts the received documents created in the quota window; the admin entity usage shows the owner's received document quota (`GetEntityUsage`).

## Events

No ReceivedDocument use case publishes a domain event and no observer watches received documents ("Move cache invalidation from observers to domain event handlers" in [TECH_DEBT](../TECH_DEBT.md)).
