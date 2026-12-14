# ReceivedDocument context

Status: maintained map of the code on `main`, last checked 2026-12-14. Start with [the system overview](OVERVIEW.md). The parties a received document stores are described in [PARTY.md](PARTY.md#parties-on-documents), the entity limit in [USER.md](USER.md#entity-limits), money in `rules/domain.md`. The planned model of a received document (document type, VAT lines, payment state instead of the approval statuses) is step 13 of [TECH_DEBT](../TECH_DEBT.md#step-13-received-documents); until then a received document is one amount with an optional tax amount.

The documents the user receives and pays: supplier, own business, date, amount, category, status and attachments. The interface calls them "Výdaje" (`received_documents.entity.*`), as [D-051](../adr/D-051-received-documents.md) decides. Received documents are entered only in the admin; the frontend shows them only in the dashboard chart (Analytics), downloads their attachments and manages the user's categories. Composition root: `ReceivedDocumentServiceProvider`.

## Entities

| Entity | Table | Code |
|---|---|---|
| Received document | `received_documents`, owned by a user; the parties and the account stored on the row | `App\Models\ReceivedDocument`, `ReceivedDocumentDTO` (only the id, owner, parties and attachments), `ReceivedDocumentId`, `ReceivedDocumentWriteData`; ports `ReceivedDocumentReadRepositoryInterface` and `ReceivedDocumentWriteRepositoryInterface` (`EloquentReceivedDocumentRepository`, mapper `EloquentReceivedDocumentMapper`) |
| Received document category | `received_document_categories`, owned by a user, `archived_at`; the name is unique per user, archived categories included | `App\Models\ReceivedDocumentCategory`, `ReceivedDocumentCategoryDTO`, `ReceivedDocumentCategoryId`, `ReceivedDocumentCategoryWriteData`; ports `ReceivedDocumentCategoryReadRepositoryInterface` and `ReceivedDocumentCategoryWriteRepositoryInterface` (`EloquentReceivedDocumentCategoryRepository`, mapper `EloquentReceivedDocumentCategoryMapper`) |
| Received document status | `statuses` of the `expense-statuses` category (draft, in review, approved, rejected, paid, cancelled), shared with the status admin | `App\Models\Status`; seeded by `ReferenceDataSeeder` |

Values: `amount` and `tax_amount` are `Money` in `ReceivedDocumentWriteData`, stored as decimals with the `currency` column. `tax_included` says whether the amount already contains the tax. The form's `tax_rate` choice is not stored: it only lets `public/assets/js/admin/forms/expense-tax-calculator.js` fill the tax amount. `ReceivedDocumentNotFoundException` answers 404 (`ExceptionHandling`). A received document refers to one category of its owner through `category_id`; the composite foreign key `(category_id, user_id)` keeps it on the owner's categories. The lines of `ls-received-document-model` take the category over (PRD section 11).

## Use cases

Commands in `app/Application/ReceivedDocument/Commands/`, Queries in `Queries/`. Everything except the frontend attachment download runs in the admin, `Admin\ReceivedDocumentCrudController` (`received-document` CRUD route in `routes/backpack/custom.php`).

| Use case | Admin | Access | Limit, rate limit |
|---|---|---|---|
| `CreateReceivedDocument` | `store` (`throttle:create`) | `received_document.create` with owner | received documents (monthly quota) |
| `UpdateReceivedDocument` | `update` | `received_document.update` with owner | — |
| `DeleteReceivedDocument` | `destroy` | `received_document.delete` (admin only) | — |
| list, show | Backpack's list and show operations, reading the model | `received_document.view` | — |
| `GetAnyReceivedDocumentAttachment` | `downloadAttachment` (`admin.received-documents.attachments.download`) | `received_document.view`, any owner | — |
| `ListSelectableReceivedDocumentCategories` | `categories` (`admin.received-documents.categories`, the category select of the form) | `received_document.create` or `received_document.update` | — |
| `GetReceivedDocumentAttachment` | frontend `ReceivedDocumentAttachmentController` (`frontend.received-documents.attachments.download`) | `received_document.view`, own document | — |

"With owner" is `Access::permissionWithOwner()` (`rules/permissions.md`): the admin's permission and the owner's `web` permission of the same name, which every frontend role holds although no frontend page writes a received document. `CreateReceivedDocumentHandler` calls `EntityLimit::assertCanCreate()` for `LimitedEntity::RECEIVED_DOCUMENT`; a received document is a monthly quota, so deleting one gives its place back (D-047). The `create` rate limiter is registered in `RouteServiceProvider`. The three Commands store or delete files outside the database, so they implement `CallsOutsideDatabaseInterface` and open their own transaction.

## Categories

The user's categories, managed in the frontend only (PRD section 5); the admin has no screen of them. Commands and the Query run through the gate as the owner with the `received_document_category.*` permissions on the `web` guard, which every frontend role holds; categories have no entity limit.

| Use case | Access | What it does |
|---|---|---|
| `ListReceivedDocumentCategories` | `received_document_category.view` | a page (`PageRequest`, `PaginatedResult`) of the owner's active or archived categories, by name in the direction the screen asks (`ascending`) |
| `CreateReceivedDocumentCategory` | `received_document_category.create` | refuses a name another category of the owner has (`ReceivedDocumentCategoryNameTakenException`, with whether that one is archived) |
| `UpdateReceivedDocumentCategory` | `received_document_category.update` | renames; the same name check |
| `RemoveReceivedDocumentCategory` | `received_document_category.delete` | deletes a category no received document uses, archives a used one; returns `ReceivedDocumentCategoryRemoval` |
| `RestoreReceivedDocumentCategory` | `received_document_category.restore` | clears `archived_at` |
| `CreateDefaultReceivedDocumentCategories` | `received_document_category.create` | the default set from `received_documents.categories.defaults.*` in the current locale, skipping names the owner has |

The name checks and the removal lock the owner's `users` row; names are compared by the column's collation (`utf8mb4_unicode_ci`), so case and accents do not tell two names apart. `OwnedReceivedDocumentCategories` (`Support/`) finds a category through the scope and holds the name check. `RegisterHandler` runs the default set for every registered account, `CreateUserHandler` for an account created in the admin with a plan role, `DevelopmentDataSeeder` for its frontend accounts. The screen is `App\Livewire\ReceivedDocument\ReceivedDocumentCategories` on `frontend.received-document-categories.index` (`ReceivedDocumentCategoryController`), linked from the user menu; it lists ten categories a page in a table sortable by name (`Sorts`) with an Active/Archived switch (`showArchived()`, as in `ProductList`), and removing asks for a confirmation in `x-dialog`.

## Creating and updating a received document

| Step | Code |
|---|---|
| Form fields | `ReceivedDocumentFormFields` (the party fields from `AdminDocumentFormFields`; the owner is a field, disabled on edit; the category select loads the chosen owner's active categories from `admin.received-documents.categories`, and for a stored document also the one it keeps (`kept`)), the list filters from `ReceivedDocumentFormFields` and `StatusFormFields` |
| Validation | `Admin\ReceivedDocumentRequest`: business, contact and category of the chosen owner, an account of the chosen contact, the supplier fields through `AdminDocumentPartyInput`, a one-off account through `DocumentPartyInput`, a status of the `expense-statuses` category, PDF, JPG or PNG attachments up to 10 MB |
| Request to Command | `toWriteData()` gives `ReceivedDocumentWriteData` with the uploads as `IncomingFile`; `owner()` is the chosen `user_id`, on update the stored owner |
| Handler | `CreateReceivedDocumentHandler`, `UpdateReceivedDocumentHandler`; a contact, category or received document of another owner is refused with `ContactNotFoundException`, `ReceivedDocumentCategoryNotFoundException` or `ReceivedDocumentNotFoundException`; a newly selected archived category with `ReceivedDocumentCategoryArchivedException`, a validation error of `category_id` (a document keeps a category archived after it was stored); the category is checked in the transaction under the owner's lock, which removing a category takes too |
| Parties | `ReceivedDocumentPartiesAssembler`: the own business becomes the customer, the contact or the one-off supplier the supplier; the account is a bank account of that contact or one-off `account_*` fields ([PARTY.md](PARTY.md#parties-on-documents)) |
| Files | `ReceivedDocumentAttachments` stores the new attachments through `ReceivedDocumentAttachmentStorageInterface` and deletes the removed ones after the commit, the rolled-back uploads otherwise; `DocumentLogoService` copies the supplier logo of the contact or the uploaded one |
| Storage | `EloquentReceivedDocumentRepository`: the owner comes from the scope, never from the data |

A received document is the opposite of an invoice: the user's business is the customer and the counterparty the supplier, so `ContactIdentityChangedException` points to `supplier_company_number` on the received document routes (`ExceptionHandling`).

## Attachments

PDF, JPG or PNG up to 10 MB each (`Admin\ReceivedDocumentRequest`), stored by `PrivateReceivedDocumentAttachmentStorage` on the private `documents` disk, the disk of the issued PDFs, as `{owner}/received-documents/{uuid}.{pdf|jpg|png}`; the extension comes from the detected MIME type. The stored path list is the `attachments` column; the original file name is not kept. The storage deletes only paths of that shape, so nothing it is handed can delete an issued PDF. Both download Queries look the file name up among the document's stored attachments (`ReceivedDocumentAttachments::read()`), so another owner's document or a name the document does not list is a 404, and `AttachmentDownload` (`app/Http/Support`) always sends the file as a download with `nosniff`. The admin detail lists each attachment as a link (column type `attachments`), the edit form (`files_list` field) links them too.

## Deleting a received document

`DeleteReceivedDocumentHandler` locks and deletes the row in its transaction and after the commit deletes the attachments (`ReceivedDocumentAttachments::delete()`) and the copy of the supplier logo (`DocumentLogoStorageInterface`); a rolled-back delete keeps the files. The repository's `update()` rereads the row with the same lock, so an update that waited for a delete finds no row, fails and discards its new files. A deleted received document cannot be restored. Nothing else in Billex refers to a received document, so no foreign key refuses the delete. The confirmation with the retention warning comes with the frontend (D-051, point 10).

## Received documents in statistics and limits

- The dashboard chart "revenue and expenses" sums `received_documents.amount` by month through Analytics' `GetRevenueExpenses` (`EloquentApiStatisticsRepository::expenses()`); amounts in different currencies are added together ("Dashboard statistics sum amounts across currencies" in [TECH_DEBT](../TECH_DEBT.md)).
- `EloquentLimitedEntityCounter` counts the received documents created in the quota window; the admin entity usage shows the owner's received document quota (`GetEntityUsage`).

## Events

No ReceivedDocument use case publishes a domain event and no observer watches received documents ("Move cache invalidation from observers to domain event handlers" in [TECH_DEBT](../TECH_DEBT.md)).
