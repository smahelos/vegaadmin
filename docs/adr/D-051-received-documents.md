# D-051: Received Documents Are Entered As the Supplier Issued Them

Status: Accepted 2026-12-11 (proposed 2026-12-10)
Product specification: [PRD: Received documents](../prd/PRD_RECEIVED_DOCUMENTS.md).
Related: [D-052](D-052-payments.md) (payments and matching), [D-044](D-044-document-tables.md) (point 3 amended by this decision), [D-050](D-050-issued-documents.md) (issued documents), [D-047](D-047-entity-limits.md) (the monthly quota), [D-045](D-045-businesses-and-contacts.md) (parties stored on documents), [D-046](D-046-money-amounts.md) (money), step 13 of [TECH_DEBT](../TECH_DEBT.md#order-of-work).

The decisions were agreed with the project owner on 2026-12-10 in a review of the whole step 13 plan, held together with the planning of payments, cash registers and matching ([D-052](D-052-payments.md)). They replace the parts of the decision of 2026-10-25 recorded in TECH_DEBT ("Expenses are not modelled as received documents") that differ: the payment state (unpaid, paid) is derived from matched payments ([D-052](D-052-payments.md)), and the VAT regime enum waits for the first regime other than the standard one.

## Context

A received document is someone else's document: the supplier issued it, the user records it. A VAT payer claims the deduction from it only when holding the tax document (§ 73 odst. 1 písm. a ZDPH), at the earliest in the period in which both the taxable supply (DUZP, § 72 odst. 5) and the receipt of the document have happened (§ 73 odst. 2), and only up to the VAT the document states (§ 73 odst. 6). A payer keeps the tax documents of received supplies for 10 years from the end of the tax period of the supply (§ 35 odst. 1 písm. b, odst. 2). A simplified tax document up to 10 000 Kč (§ 30) need not state the customer, the base or the VAT (§ 30a); its VAT is then the total minus the total divided by 1 plus the rate (§ 37 písm. b). A document in a foreign currency states its VAT in Czech crowns (§ 29 odst. 1 písm. l). These paragraphs were checked against the consolidated ZDPH for 2026, not with an accountant.

Today an expense is one amount with an optional tax amount and a `tax_included` flag. It has a free reference number, one date, a category from reference data shared by all users and approval statuses (draft, in review, approved, rejected, paid, cancelled) that a sole trader does not use. It is entered only in the admin, its attachments lie on the public disk, and deleting it bypasses a use case and leaves its files on the disk. Besides tax documents the user pays insurance, fees and instalments that have no tax document and are matched only with the bank.

Billex is not in production; no stored expense has to be converted.

## Decision

### Names and tables

1. **"Expense" becomes "received document" everywhere in the code.** The Expense context becomes the ReceivedDocument context: the tables, the classes, the routes, the permissions (`received_document.*` on both guards), the entity limit (LimitedEntity case RECEIVED_DOCUMENT, the `received_documents` column of the role limits) and the translation file (`lang/*/received_documents.php`). The interface keeps the word "Výdaje" (and its counterparts in de, en, sk).
2. **One common table `received_documents`** with a `type` backed by an enum ([D-044](D-044-document-tables.md), point 1). The first version has no type-specific table: every field of the three types is in the common table, because each is optional for some type, present on several, or searched and filtered by (the supplier's document number, the date of receipt, the reference). The type rules are kept by the Domain class of each type ([D-044](D-044-document-tables.md), point 4) and by CHECK constraints. A type-specific table comes with the first type that has a required field or a foreign key of its own (a received corrective document, an advance invoice).
3. **Received documents have their own VAT line table** `received_vat_lines` (base, rate, VAT; a real foreign key to `received_documents`), with the same columns as `vat_lines` of issued documents. [D-044](D-044-document-tables.md) point 3 is amended: VAT lines by rate are shared as a shape and a value object, not as a table, because a foreign key refers to one table and the VAT of the two directions is decided differently (computed at issue, point 7 of [D-050](D-050-issued-documents.md), against entered as received, point 7 below). The VatLine value object moves from the Invoice context to Shared.
4. **Lines** in `received_document_lines`: a description, a category, the small-asset flag, and either a base with a rate (a received invoice or receipt with VAT, point 8) or an amount (a document without VAT and every other expense). A line has no quantity and no unit price: it breaks the document down by what the money was spent on, it does not copy the supplier's items.

### Types

5. **Three types in the first version.**
   - **Received invoice**: a supplier (a contact or a one-off supplier with a stored account, [D-045](D-045-businesses-and-contacts.md)), the supplier's document number, the issue date, the DUZP, the date of receipt, the due date, the VAT summary by rate and the lines.
   - **Receipt** (simplified tax document, § 30): as a received invoice without the due date; the customer need not be stated; a receipt in CZK above 10 000 Kč is refused. A receipt in another currency is not checked until exchange rates (step 16).
   - **Other expense** (insurance, fees, instalments): no tax document and no VAT. A payee (a contact or a one-off), a date, an amount, the lines with their categories and an optional reference (a contract number, a variable symbol) for bank matching.
6. **Every received document belongs to an own business** (the customer, [D-045](D-045-businesses-and-contacts.md)) and has one currency; every amount, the VAT summary included, is in that currency. The VAT in Czech crowns and the exchange rate of a foreign-currency document come with step 16, as for issued documents. No due date and no payment method are stored except the due date of a received invoice: how and when a document was paid is a payment of the Payment context ([D-052](D-052-payments.md)).

### VAT

7. **The VAT summary is entered as the document states it and is the source of truth.** Billex does not recompute it from the lines or round it differently: the deduction is limited to the VAT the document states (§ 73 odst. 6). The sum of the line bases of a rate equals the base of that rate in the summary; the form prefills one line for the whole document. A receipt that states only its total and rate gets its VAT computed by § 37 písm. b (total − total / (1 + rate), rounded to 2 places half up) and its base as the rest; the user overwrites both when the receipt states them.
8. **Two VAT payer flags are fields of the document.** The customer's flag is prefilled from the own business, the supplier's from the contact (a new VAT payer flag of the contact in the Party context) or entered with a one-off supplier; both are editable on the document, because a business or a supplier that registered during the year has older documents recorded later. A later change of the business or the contact changes no stored document. A received invoice or receipt **has VAT** when both flags are set: it has a VAT summary and requires the date of receipt. Otherwise it has neither and carries only a total: a non-payer deducts nothing, and a non-payer supplier states no VAT. An other expense has no VAT whatever the flags. Billex stores the DUZP and the date of receipt and does not compute the deduction period.

### Life cycle

9. **A received document is never locked.** The owner creates, edits and deletes it in the frontend (Livewire, like invoices); it has no draft, no issue and no number of its own. The admin only reads: the list, the detail and the attachments ([D-050](D-050-issued-documents.md), Consequences). The approval statuses and their `statuses` rows go away.
10. **Deleting runs a use case** that deletes the row and, after the commit, its attachments and the copy of the supplier logo. The confirmation warns that a payer keeps a tax document for 10 years. Once payments exist ([D-052](D-052-payments.md)), a document with a matched payment is unmatched before it can be deleted.
11. **A duplicate is refused:** a unique index on the owner, the supplier's company number and the supplier's document number; the domain exception is shown as a validation error. A supplier without a company number and an other expense (no supplier's document number) are not checked.
12. **The monthly quota** ([D-047](D-047-entity-limits.md)) counts received documents of all three types at creation; deleting one gives its place back.

### Attachments and categories

13. **Attachments are on the private `documents` disk** (the disk of the stored PDFs, [D-050](D-050-issued-documents.md), point 8), in the owner's directory, downloaded only through a route that checks the owner (frontend) or `received_document.view` (admin). PDF, JPG and PNG, up to 10 MB each, several per document, optional. An attachment is the document as received and is never changed; replacing one deletes the old file.
14. **Categories belong to the user** (`received_document_categories` with an owner, `received_document_category.*` on the `web` guard). A new account gets a default set that the user edits in the frontend; a category used by a line is archived, not deleted. The shared reference data and the admin CRUD of expense categories go away.

### Statistics

15. **Statistics count the base** of received invoices and receipts with VAT from their VAT lines, the total of those without VAT and the amount of an other expense, in the period of the DUZP (an other expense: its date). They read the stored rows and never recompute.

## Alternatives

| Option | Reason rejected |
|---|---|
| One `vat_lines` table with two nullable foreign keys and a CHECK that exactly one is set | The table of issued documents changes for received ones, and every query of either direction filters by the other key |
| One supertype table `documents` over both directions | A large change of step 12 for two directions that share parties and VAT lines but not their life cycle, numbering or who decides the VAT |
| Billex computes the VAT of a received document from the lines | The deduction is limited to the VAT the supplier stated (§ 73 odst. 6); a different rounding would claim more or less than the document |
| Lines with quantity and unit price, copied from the supplier's items | Slow to enter, and nothing reads the items: the VAT return reads the summary, the categories need only the breakdown |
| The VAT payer flag taken from the business at entry, not editable | Wrong for documents entered after the business registered for VAT |
| Only the customer's flag, a document from a non-payer supplier entered by clearing it | The flag would mean two things: whether the business is a payer and whether the document states VAT |
| The supplier's VAT payer status derived from its VAT number | An identified person has a VAT number without being a payer |
| Billex computes the deduction period from the DUZP and the date of receipt | The period follows from both stored dates; computing it belongs to the VAT return, which is not part of this step |
| A type-specific table for the receipt (no customer) | The customer is optional, not a field only the receipt has; the table would be empty |
| Keeping "expense" in the code with "received" only in the tables | Two words for one thing in every class, route and permission |
| A payment state (unpaid, paid) set by hand | A paid state without a payment cannot be matched with the bank; the payment state is derived from the matched payments ([D-052](D-052-payments.md)) |
| A VAT regime enum with only the standard regime | A column nothing reads; it comes with the first other regime (reverse charge, acquisition from the EU) |
| Converting stored expenses in a migration | Billex is not in production; the development database is rebuilt and the seeder creates its received documents through the Commands |

## Consequences

- Step 13 delivers in the branches of [PRD section 11](../prd/PRD_RECEIVED_DOCUMENTS.md#11-delivery). The rename branch also renames `docs/system/EXPENSE.md`, the bounded context in `AGENTS.md` and [the system overview](../system/OVERVIEW.md).
- Contacts get a VAT payer flag ([PRD: Businesses and contacts](../prd/PRD_BUSINESSES_AND_CONTACTS.md) is extended in the branch that adds it).
- Step 14, payments ([D-052](D-052-payments.md)), adds the payment state of received documents derived from matched payments, and the rule that a matched document is unmatched before deleting.
- The small-asset flag is stored for a later asset register, which is not part of this step (a TECH_DEBT item).
- Exchange rates (step 16) add the rate and the VAT in Czech crowns to a foreign-currency received document; the kontrolní hlášení needs them.
- The decisions that depend on the law are to be confirmed by an accountant before production (step 25): the date of receipt as the only input of the deduction period, the receipt VAT computed by § 37 písm. b, the 10 000 Kč limit of a receipt in a foreign currency, and the retention of a non-payer's documents (accounting and income tax law, not checked).
- Revisit when a received type needs its own required field or foreign key (point 2), or when the VAT return reads received documents.
