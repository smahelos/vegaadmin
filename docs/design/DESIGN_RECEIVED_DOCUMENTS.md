# Technical Design: Received Documents

Date: 2026-12-15. Status: agreed technical specification (project owner, 2026-12-15).
Product requirements: [PRD: Received documents](../prd/PRD_RECEIVED_DOCUMENTS.md). Decision: [D-051](../adr/D-051-received-documents.md), with [D-044](../adr/D-044-document-tables.md) (document tables) and [D-046](../adr/D-046-money-amounts.md) (money). Current code: [RECEIVED_DOCUMENT.md](../system/RECEIVED_DOCUMENT.md).

This document specifies how the branch `ls-received-document-model` of PRD section 11 is built: the schema, the Domain classes of the three types, the VAT summary and the order of delivery in three pull requests. Product behaviour is the PRD's; where this document and the PRD disagree, the PRD wins and this document is corrected. Decisions this document makes beyond the PRD and D-051 are marked **(decision)**; each was agreed with the project owner on 2026-12-15 with the alternatives stated next to it.

## 1. Schema

The development database is rebuilt (`migrate:fresh --seed`), so the migration converts no stored row: it deletes the received documents before it changes the table (D-051, Alternatives). Their attachments stay on the disk of the development machine.

### `received_documents`

| Column | Received invoice | Receipt | Other expense | Change |
|---|---|---|---|---|
| `type` | `received_invoice` | `receipt` | `other_expense` | new, `varchar(30)`, the ReceivedDocumentType enum |
| `user_id`, `business_id`, `contact_id`, `bank_account_id`, the `supplier_*`, `customer_*`, `account_*` and `supplier_logo` columns | yes | yes | yes | unchanged |
| `number` | required | required | `NULL` | new, `varchar(50)`, the supplier's document number (the length of `issued_documents.number`) |
| `reference` | optional | optional | optional | renamed from `reference_number` |
| `issue_date` | required | required | `NULL` | new |
| `tax_point_date` | required (DUZP) | required (DUZP) | `NULL` | new, as `issued_documents.tax_point_date` **(decision)** |
| `expense_date` | `NULL` | `NULL` | required | renamed from `date` **(decision)** |
| `received_date` | with VAT | with VAT | `NULL` | new, the date of receipt |
| `due_date` | optional | `NULL` | `NULL` | new |
| `is_customer_vat_payer`, `is_supplier_vat_payer` | required | required | `NULL` | new, `boolean` |
| `total` | yes | yes | yes | renamed from `amount`, `decimal(18,2)` as `issued_documents.total` **(decision)** |
| `currency` | yes | yes | yes | unchanged |
| `note` | optional | optional | optional | renamed from `description` |
| `attachments` | yes | yes | yes | unchanged |

Dropped: `category_id` (moves to the lines), `tax_amount`, `tax_included`, `status_id`, `payment_method_id`.

- **The DUZP is `tax_point_date`, the date of an other expense `expense_date` (decision, 2026-12-15).** The DUZP is a concept both directions share and later steps read in both: the exchange rate of the DUZP (step 16) and the VAT return, which reads the DUZP and the date of receipt of tax documents only. So it has the name and the meaning of `issued_documents.tax_point_date`, as `issue_date` has. The date of an other expense is the day the expense belongs to (charged or due), not a DUZP and not the payment date, which the matched payment carries after step 14 ([D-052](../adr/D-052-payments.md)); "expense" is the word of the type `other_expense`. The month a document belongs to in the statistics and the date column of the list are `COALESCE(tax_point_date, expense_date)`, in the statistics repository and in the sort allowlist of the list only; the lists of one owner are small enough without an index on the expression. The rejected alternative, one `date` column for both, made a plain `GROUP BY` possible but gave the column a name that does not say which date it is.
- **`total` is stored for every type (decision).** On a document with VAT it is the sum of its `received_vat_lines`, computed by the Domain class and written with them, as `issued_documents.total` is. The list and the quota read one table without a join, and the revenue chart sums `total` of the documents without VAT. The alternative, no column for documents with VAT, makes `total` nullable and every list a join with a `SUM`.
- **The flags are `NULL` on an other expense**, not `false`: it has no flags (PRD 3.1), and `false` would read as "a non-payer".

CHECK constraints (MySQL 8 enforces them; each is named `received_documents_<rule>`):

| Name | Rule |
|---|---|
| `tax_document` | `type = 'other_expense'` or `number`, `issue_date`, `tax_point_date`, `is_customer_vat_payer` and `is_supplier_vat_payer` are all `NOT NULL` and `expense_date` is `NULL` |
| `other_expense` | `type <> 'other_expense'` or `expense_date` is `NOT NULL` and `number`, `issue_date`, `tax_point_date`, `received_date`, `due_date` and both flags are all `NULL` |
| `received_date` | `(received_date IS NOT NULL) = (COALESCE(is_customer_vat_payer, 0) AND COALESCE(is_supplier_vat_payer, 0))`: the date of receipt exactly on a document with VAT |
| `due_date` | `due_date IS NULL OR type = 'received_invoice'` |
| `total` | `total >= 0` |
| `bank_account_contact` | unchanged |

Indexes: the existing ones without the dropped columns, and `UNIQUE (user_id, supplier_company_number, number)`, the duplicate check (D-051, point 11). MySQL ignores a unique key with a `NULL` part, so a supplier without a company number and an other expense are not checked, as PRD 4.4 says.

### `received_vat_lines`

`id`, `document_id` (foreign key to `received_documents`, `cascadeOnDelete`), `rate` `decimal(5,2)`, `base` and `vat` `decimal(18,2)`, timestamps: the columns of `vat_lines` (D-051, point 3). In addition `UNIQUE (document_id, rate)`, because a summary has one row per rate, and CHECK `base >= 0 AND vat >= 0`.

### `received_document_lines`

| Column | Note |
|---|---|
| `id`, `document_id` | foreign key to `received_documents`, `cascadeOnDelete` |
| `description` | `varchar(255)` |
| `category_id` | foreign key to `received_document_categories`, `restrictOnDelete` |
| `is_small_asset` | `boolean`, default false |
| `rate` | `decimal(5,2)`, `NULL` on a document without VAT |
| `amount` | `decimal(18,2)`, CHECK `amount >= 0`: the base of its rate on a document with VAT, the amount otherwise |

- **One `amount` column with a nullable `rate` (decision)** instead of separate `base` and `amount` columns: a line has exactly one of them (D-051, point 4), and the rate says which one it is.
- **The category is a plain foreign key (decision).** Keeping a line on its owner's categories through a composite key would need `user_id` on every line. The handler already checks the category under the owner's lock (`OwnedReceivedDocumentCategories`), as it does for the document today, and a category is deleted only when no line uses it.
- An update deletes and inserts the lines and the VAT summary of the document: nothing refers to a line or a VAT line.

### Reference data

The `expense-statuses` category held the only statuses Billex has: invoices keep theirs in the InvoiceStatus enum, and the payment state of a received document is derived from matched payments ([D-052](../adr/D-052-payments.md)). So the whole status entity goes in pull request 1 (decided 2026-12-15): the tables `statuses` and `status_categories`, App\Models\Status, App\Models\StatusCategory, both admin screens with the `status.*` and `status_category.*` permissions, StatusFormFields, `lang/*/statuses.php` and the statuses of `ReferenceDataSeeder`. This closes "Status labels are translated in the model" in [TECH_DEBT](../TECH_DEBT.md).

## 2. Domain

### Types (D-044, point 4)

Issued documents keep their type rules in DTOs and `CorrectiveDocumentService`. Received documents follow D-044, point 4: one class per type, whose constructor refuses what the type does not allow, so an instance is always a valid document of that type. All are immutable value objects in `app/Domain/ReceivedDocument/ValueObjects/`:

| Class | Holds |
|---|---|
| ReceivedInvoice | a ReceivedTaxDocument and the due date |
| Receipt | a ReceivedTaxDocument; refuses a CZK total above 10 000 Kč (ReceiptAboveLimitException, PRD 3.1) |
| OtherExpense | the expense date, the total and the lines; no rate on any line |
| ReceivedTaxDocument | what a received invoice and a receipt share: the number, the issue date, the DUZP, both flags and either the VAT summary with the date of receipt or the total, and the lines |
| ReceivedDocumentLine | the description, the category, the small-asset flag, the rate (or none) and the amount |

ReceivedTaxDocument has two named constructors, so a document cannot be half of each:

- withVat (the date of receipt, the VAT lines and the lines): both flags set, at least one VAT line, one VAT line per rate; every line has a rate of the summary, and the line amounts of each rate add up to its base (LinesDoNotMatchVatSummaryException); the total is the sum of the bases and VATs.
- withoutVat (both flags, the total and the lines): not both flags set, no line with a rate, and the line amounts add up to the total (LinesDoNotMatchTotalException, shared with OtherExpense).

Every amount is `Money` in the currency of the document: a line or VAT line in another currency is refused. Negative amounts are refused (`NegativeAmountException`) until received corrective documents exist.

`ReceivedDocumentWriteData` keeps the parties, the account, the attachments and the logo, and gets the reference, the note and `ReceivedInvoice|Receipt|OtherExpense $document`. The type is not a field: it follows from the class. `ReceivedDocumentDTO` carries the same union, built by the mapper from the row, its lines and its VAT lines; there is no interface over the three classes, because only the mapper and the detail view read them and both `match` on the class. The DTO gets the union in pull request 2, with the frontend detail as its first reader; pull request 1 keeps it minimal, because Larastan's dead code check refuses properties nothing reads.

### VAT summary

- `VatLine` moves from `App\Domain\Invoice\ValueObjects` to App\Domain\Shared\Tax\ValueObjects (D-051, point 3); the issued side changes only its imports.
- The VAT of a receipt that states only its total (§ 37 písm. b, PRD 4.2) is a named constructor of VatLine: VAT = total × r / (10 000 + r), where r is the rate times 100, so the division is by an integer and exact before the one rounding to 2 places half up (`Money::multiply()`, `Money::divideRounding()`); the base is the total minus the VAT. It equals total − total / (1 + rate) without an intermediate rounding. It comes with the form in pull request 3, its first caller.
- The rates offered are those of the `taxes` reference data; the form validates them (`Rule::in`), the Domain checks only that a rate is a decimal.

### Duplicates

The repository turns the duplicate-key error (1062) of the unique index into ReceivedDocumentDuplicateException, which the form shows at the document number (PRD 4.4). The index, not a query before the insert, is the check, so two concurrent saves cannot both pass.

## 3. Application

- `CreateReceivedDocument` keeps its shape: the quota, the category check under the owner's lock (now for every line), the parties, the logo and the attachments. Its access becomes `Access::permission(Permission::RECEIVED_DOCUMENT_CREATE)` for the owner only, as `CreateInvoice`: the admin no longer creates received documents, so `received_document.create` and `received_document.update` leave the `backpack` guard (`add-permission`).
- UpdateReceivedDocument is deleted with the admin form in pull request 1 and comes back with the frontend form in pull request 3, because Larastan's dead code check refuses a use case nothing calls.
- `DeleteReceivedDocument` is unchanged; the admin keeps calling it until the frontend detail deletes (PRD section 11, branch `ls-received-document-delete`).
- `RemoveReceivedDocumentCategory`: a category is used when a line uses it.
- ListSelectableReceivedDocumentCategories, the admin route `admin.received-documents.categories` and their request and resource are deleted with the admin form; pull request 3 reads the active categories through `ListReceivedDocumentCategories`.

## 4. Delivery

### Admin (pull request 1)

`ReceivedDocumentCrudController` keeps the list, the show and the delete operations (PRD section 7). The list shows the type, the supplier, the number, the date, the total and the owner. The detail adds the dates, both flags, the VAT summary, the lines with their categories and the attachment links. Admin\ReceivedDocumentRequest, ReceivedDocumentFormFields, tests/Support/BuildsReceivedDocumentInput.php and public/assets/js/admin/forms/expense-tax-calculator.js are deleted.

### Frontend list, detail and delete (pull request 2)

- A Livewire list of the owner's received documents (`frontend.received-documents.index`) with the type, the supplier, the number and the total, paginated by `Paginates` and sortable by an allowlist (`rules/frontend.md`): by the date (the DUZP of a tax document, the expense date of an other expense; newest first by default) or by the supplier, not by the total, because the totals are in different currencies. The only filter is the type. A detail page per document with the attachment links.
- Deleting from the detail confirms in `x-dialog` with the retention warning of PRD section 6. The admin delete operation goes away and `received_document.delete` moves from the `backpack` guard to the frontend roles on `web`.
- "Výdaje" in the main navigation. The Queries are new: a page of the owner's documents and one document with its category names.

### Frontend form (pull request 3)

- One Livewire component for create and edit, with form objects (decided 2026-12-15; this pull request adds the sentence "a document form is one Livewire component with form objects" to `rules/frontend.md`). The type is chosen first; the component shows the fields of the type, prefills one line for the whole document, prefills the flags from the business and the contact and computes the VAT of a receipt from its totals.
- The form validates the input (required fields of the type, amounts with the amount rule of the subscription request, rates of the reference data, attachments) and turns the Domain exceptions into errors at their fields; the Domain classes are the business check, the form only the input check (`rules/application.md`).
- A new shared party selection for Livewire document forms, in the Party context: the own business, a contact or a one-off party, and the account. On a received document the contact is the supplier and the account is the contact's; an invoice moves to it with "Invoice forms" in step 23 and `DocumentPartyPicker` is deleted then. Which of the Invoice context's party Queries (`ListDocumentContacts`, `GetDocumentContact`, …) move to the Party context is settled at the start of the pull request.
- Attachments are uploaded through Livewire's temporary uploads, which Billex already uses for party logos (`EditsPartyLogo`): the form validates each file as PDF, JPG or PNG up to 10 MB before the Command stores it.
- Decided 2026-12-16: the eight document party Queries move from the Invoice to the Party context; the input rules stay in the form object `ReceivedDocumentDetailsForm`, because no request shares them; `UpdateReceivedDocument` reads the row with `findByIdForUpdate()` inside its transaction and deletes the replaced files after the commit, tested with two interleaved updates (the invoice handlers keep their own item in [TECH_DEBT](../TECH_DEBT.md)); the type can change on edit; a one-off supplier can be saved to the contacts, as on invoices; the amount rule is the shared `AmountRule`, used by the subscription request and the corrective document form too.

### Statistics and limits

`EloquentApiStatisticsRepository::expenses()` sums `total` instead of `amount` in pull request 1, by the month of `COALESCE(tax_point_date, expense_date)`, so the chart keeps its behaviour; counting the base is `ls-received-document-statistics`. The quota counter reads `created_at` and does not change.

## 5. Seeder, factory and translations

- `DevelopmentDataSeeder` creates its received documents through `CreateReceivedDocument`: received invoices with and without VAT, receipts and other expenses, with one to three lines in the user's categories. After each Command it sets `created_at` to the document's date, as it does for issued invoices, so the seeded documents do not use up the current month's quota.
- `ReceivedDocumentFactory` writes an other expense with one line for its whole total in a new category of the owner, for tests that need a stored document and nothing more: the mapper builds an other expense only with lines that add up to its total. A document with lines and VAT lines is built through `CreateReceivedDocument` (`tests/Support/BuildsReceivedDocuments.php`), so it passes the Domain checks; the CHECK constraint tests compose the columns of each type themselves.
- `lang/*/received_documents.php` gets the types (`received_documents.types.*`), the new fields and the Domain exception messages (`add-translation`); the status keys go away.

## 6. Tests

- Unit: each type class, the sums by rate and the total, the 10 000 Kč limit, the § 37 computation with a rounding boundary (pull request 3).
- Feature: the CHECK constraints and the duplicate index against MySQL, the Create use case with lines and VAT lines, removing a category used by a line, the admin list and detail read-only, the seeder through the Commands. Pull requests 2 and 3 add the Livewire tests of the list, the delete and the form.

## 7. Delivery

Three stacked pull requests, each green on its own; PRD section 11 replaces the row `ls-received-document-model` with them.

| Branch | Content | Criteria |
|---|---|---|
| `ls-received-document-model` | sections 1–3, the admin read-only, the seeder, the statistics column | A04, A12, A15; the Domain part of A03, A06, A07, A10 |
| `ls-received-document-list` | the frontend list, detail and delete | A13 |
| `ls-received-document-form` | the frontend form, the shared party selection, UpdateReceivedDocument, the § 37 computation, the sentence in `rules/frontend.md` | A01–A03, A05–A10 |

The first one closes "Status labels are translated in the model", the last one "Expenses are not modelled as received documents" and "Expense amounts that Money cannot read end with a 500" in [TECH_DEBT](../TECH_DEBT.md).
