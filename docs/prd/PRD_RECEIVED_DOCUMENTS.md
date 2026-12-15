# PRD: Received Documents

Date: 2026-12-10. Version: 1.1. Status: approved product specification (project owner, 2026-12-11; section 5 refined 2026-12-14, section 11 split into three branches 2026-12-15).
Decision: [D-051](../adr/D-051-received-documents.md). Related: [D-044](../adr/D-044-document-tables.md) (document tables), [D-050](../adr/D-050-issued-documents.md) and [PRD: Issued documents](PRD_ISSUED_DOCUMENTS.md) (the issued counterpart), [PRD: Entity limits](PRD_ENTITY_LIMITS.md) (the monthly quota), [PRD: Businesses and contacts](PRD_BUSINESSES_AND_CONTACTS.md) (parties on documents), step 13 of [TECH_DEBT](../TECH_DEBT.md#order-of-work).

The product decisions were agreed with the project owner on 2026-12-10, together with the planning of payments, cash registers and matching ([PRD: Payments](PRD_PAYMENTS.md)). The legal basis was checked against the consolidated ZDPH for 2026, not with an accountant; section 9 lists what an accountant confirms before production.

## 1. Problem and goal

A user records the documents of what the business bought and paid: supplier invoices, receipts, and payments without a tax document such as insurance, fees and instalments. A VAT payer claims the VAT deduction from them and keeps them for 10 years. Today an expense is one amount with an optional tax amount, one date, a category shared by all users and approval statuses a sole trader does not use; it is entered only in the admin, and its attachments can be downloaded by anyone who has their URL.

The goal is that:

- the owner enters a received document in the frontend as the supplier issued it: its type, the supplier's number, its dates, its VAT summary by rate and a breakdown by the user's own categories;
- the VAT summary and the dates a payer needs for the deduction are stored as the document states them, and Billex does not recompute them;
- attachments are private, and statistics compare the base of expenses with the base of revenue.

## 2. Terms

- **Received document**: a document the user records about something the business bought or paid: a received invoice, a receipt or an other expense. The interface calls them "Výdaje" (expenses).
- **Received invoice**: a tax document a supplier issued to the business.
- **Receipt**: a simplified tax document up to 10 000 Kč (§ 30 ZDPH); it need not state the customer, the base or the VAT.
- **Other expense**: a payment without a tax document and without VAT (insurance, fees, instalments, a contract payment).
- **Document with VAT**: a received invoice or receipt where both the own business and the supplier are VAT payers (3.2). Every other document, an other expense included, is without VAT.
- **VAT summary**: the base, the rate and the VAT of each rate as the document states them.
- **Line**: one part of the breakdown of a document by what the money was spent on: description, category, small-asset flag and its base with a rate or its amount.
- **DUZP**: the date of the taxable supply (datum uskutečnění zdanitelného plnění).
- **Date of receipt**: the day the business received the tax document; with the DUZP it decides the earliest period of the VAT deduction (§ 73 odst. 2).

## 3. Types and their fields

### 3.1 Fields by type

| Field | Received invoice | Receipt | Other expense |
|---|---|---|---|
| Own business (the customer) | required | required | required |
| Supplier or payee: a contact or a one-off, with a stored bank account | supplier, required | supplier, required | payee, required |
| Supplier's document number | required | required | — |
| Reference (contract number, variable symbol) | optional | optional | optional |
| Issue date | required | required | — |
| DUZP | required | required | — |
| Date | — | — | required |
| Date of receipt | with VAT: required | with VAT: required | — |
| Due date | optional | — | — |
| Customer's VAT payer flag | prefilled from the business, editable | prefilled from the business, editable | — |
| Supplier's VAT payer flag | prefilled from the contact or entered with a one-off supplier, editable | prefilled from the contact or entered with a one-off supplier, editable | — |
| VAT summary by rate | with VAT: required | with VAT: required (computed from the totals of the rates, 4.2) | — |
| Total | without VAT: required | without VAT: required | required |
| Currency | required | required | required |
| Lines | at least one | at least one | at least one |
| Note | optional | optional | optional |
| Attachments | optional | optional | optional |

- An empty DUZP is prefilled with the issue date.
- The currency is prefilled with the default currency of the business. Every amount, the VAT summary included, is in the document's currency.
- A receipt in CZK whose total is above 10 000 Kč is refused as a validation error of the total. A receipt in another currency is not checked (exchange rates come with step 16).
- The supplier is chosen from the contacts or entered as a one-off supplier, as on invoices; the parties and the bank account are stored on the document ([PRD: Businesses and contacts](PRD_BUSINESSES_AND_CONTACTS.md)).

### 3.2 VAT payer flags

- The customer's flag is prefilled from the VAT payer flag of the selected own business. The supplier's flag is prefilled from the VAT payer flag of the selected contact; a one-off supplier has it among its fields. Both can be changed on the document, because a business or a supplier that registered during the year has older documents recorded later.
- A contact has a VAT payer flag in its form; a new contact is a non-payer until the user sets it, as a business created in the form is ([PRD: Issued documents](PRD_ISSUED_DOCUMENTS.md), section 6).
- A received invoice or receipt with both flags set is a document with VAT: it requires the date of receipt and a VAT summary, and its total is the sum of the summary.
- Every other received invoice or receipt has no date of receipt and no VAT summary, only a total: a non-payer deducts nothing, and a non-payer supplier states no VAT.
- Changing the flag of the business or the contact later changes no stored document.

## 4. Entering a received document

### 4.1 Form

- The owner creates, edits and deletes received documents in the frontend: a list, a form and a detail, like invoices. The type is chosen first; the form shows the fields of that type (3.1).
- The form prefills one line for the whole document. The user splits it into more lines, each with its own category, small-asset flag and base or amount.
- Saving is refused when a required field of the type is missing or a rule of 4.2 or 4.3 is broken; the error is shown at its field and nothing is stored.

### 4.2 VAT summary

- On a document with VAT the user enters the summary as the document states it: for each rate its base and VAT. Billex stores the entered values and does not recompute or round them.
- The rates offered are the Czech rates of the VAT rate reference data ("VAT rates by the supplier's country" in [TECH_DEBT](../TECH_DEBT.md)).
- For a receipt the user enters the total of each rate; Billex computes the VAT of the rate as total − total / (1 + rate), rounded to 2 places half up (§ 37 písm. b), and the base as the total minus the VAT. When the receipt states its base and VAT, the user overwrites the computed values.
- The sum of the line bases of a rate equals the base of that rate in the summary, and every line has a rate of the summary.

### 4.3 Totals and lines

- A document without VAT has a total; the sum of the line amounts equals it.
- The total of a document with VAT is the sum of the bases and the VAT of the summary.
- Amounts are `Money` in the document's currency; a malformed amount (`.50`, `+50`) is a validation error, never a server error.

### 4.4 Duplicates

- A received document with the same supplier's company number and supplier's document number as another document of the same owner is refused as a validation error of the document number.
- A supplier without a company number and an other expense are not checked.

### 4.5 Attachments

- A document has any number of attachments, none required: PDF, JPG or PNG, up to 10 MB each.
- Attachments are stored privately. The owner downloads them from the detail of the document; nobody downloads them without signing in, and no other user downloads them.
- An attachment is never changed; removing one from the document deletes its file after the document is saved.

## 5. Categories

- Categories belong to the user. A new account gets a default set of categories, which the user renames, adds to and archives in the frontend, on a screen in the user menu.
- The default set: Materiál a zboží, Služby, Nájem a energie, Telefon a internet, Software a předplatné, Cestovné a doprava, Pohonné hmoty, Marketing, Pojištění, Poplatky, Kancelářské potřeby, Ostatní. The names are stored in the interface language in which the account is created and are the user's own text afterwards: a later change of the language does not translate them. Every account of a frontend role gets the set, whether registered or created in the admin; an admin account does not.
- The names of a user's categories are unique, archived ones included. A name that an archived category holds is refused with a hint to restore that category.
- A line has one category, chosen from the user's active categories. A stored line keeps a category archived later.
- One action removes a category: a category used by no line is deleted; a used one is archived, the message says which happened, and it can be restored. Archived categories are not offered on new lines.
- Categories are not limited by the entity limits.

## 6. Changing and deleting

- A received document has no draft, no issue and no lock: the owner edits every field at any time.
- The owner deletes a document after a confirmation that warns that a VAT payer keeps the tax documents of received supplies for 10 years (§ 35 ZDPH). Deleting removes the document, its attachments and the copy of the supplier logo; a deleted document cannot be restored.
- Once payments can be matched ([PRD: Payments](PRD_PAYMENTS.md)), a document with a matched payment is unmatched before it can be deleted.

## 7. Admin, limits and statistics

- The admin shows received documents read-only: the list, the detail and the attachments, each as a link that downloads the file. It cannot create, edit or delete them. The admin screen of expense categories is removed.
- The monthly quota of received documents counts documents of all three types created in the quota window and is checked at creation ([PRD: Entity limits](PRD_ENTITY_LIMITS.md), section 3); deleting one gives its place back.
- The revenue-and-expenses chart sums, per month of the DUZP (an other expense: its date), the base of documents with VAT from their VAT summary and the total of documents without VAT, other expenses included. Expenses in different currencies are still added together until step 17.

## 8. Exclusions

- The payment state of a received document, payments, cash registers and matching with the bank ([PRD: Payments](PRD_PAYMENTS.md), step 14).
- Received corrective documents, advance invoices and tax documents for a received payment.
- VAT regimes other than the standard one (reverse charge, acquisition from the EU).
- The exchange rate and the VAT in Czech crowns of a foreign-currency document (step 16).
- The VAT return, the kontrolní hlášení and the computed deduction period.
- An asset register built from the small-asset flag.
- Reading a document from its attachment (OCR) and importing documents.
- Converting stored expenses: the development database is rebuilt.

## 9. Legal points to confirm with an accountant

To be confirmed before production (step 25), not before delivering this document:

- the DUZP and the date of receipt as the only inputs of the deduction period (§ 72 odst. 5, § 73 odst. 2);
- the VAT of a receipt that states only its total, computed by § 37 písm. b;
- the 10 000 Kč limit of a receipt in a foreign currency;
- whether an other expense ever needs a VAT field;
- the retention of a non-payer's received documents (accounting and income tax law, not checked);
- the fields of the kontrolní hlášení the received documents must provide.

## 10. Acceptance criteria

| ID | Criterion |
|---|---|
| A01 | The owner creates a received invoice, a receipt and an other expense in the frontend; each form requires the fields of its type (3.1) and refuses the fields the type does not have. |
| A02 | The customer's VAT payer flag of a new document is prefilled from the selected business, the supplier's from the selected contact or entered with a one-off supplier; both can be changed, and a later change of the business or the contact changes no stored document. |
| A03 | A received invoice or receipt with both flags set requires the date of receipt and a VAT summary; with either flag unset it has neither and requires a total. |
| A04 | The stored VAT summary equals the entered one, base and VAT of each rate unchanged. |
| A05 | A receipt with only a total of each rate gets its VAT computed by § 37 písm. b and its base as the rest; entered base and VAT replace the computed ones. |
| A06 | A receipt in CZK with a total above 10 000 Kč is refused; a receipt in another currency is not checked. |
| A07 | A document whose line bases of a rate differ from the base of the rate in the summary, or whose line amounts differ from the total, is refused and nothing is stored. |
| A08 | The form prefills one line for the whole document; every line has a category of the user and a small-asset flag. |
| A09 | A malformed amount is refused as a validation error, never a server error. |
| A10 | A second document of the same owner with the same supplier's company number and document number is refused as a validation error; documents of a supplier without a company number are not checked. |
| A11 | Attachments are PDF, JPG or PNG up to 10 MB each, several per document; they are not reachable without signing in, another user gets a 404, and removing one deletes its file. |
| A12 | The admin shows the list and the detail read-only, with a download link for each attachment, and offers no create, edit or delete. |
| A13 | Deleting a document asks for a confirmation with the retention warning and removes the row, its attachments and the copy of the supplier logo. |
| A14 | A new account of a frontend role, registered or created in the admin, has the default categories in the language it was created in; the user adds, renames, removes and restores categories; removing deletes an unused category and archives a used one; a name already held by another category of the user is refused; an archived category is not offered on a new line. |
| A15 | The monthly quota counts received documents of all three types at creation, and deleting one gives its place back. |
| A16 | The revenue-and-expenses chart counts the base of documents with VAT and the total of documents without VAT, other expenses included, in the month of the DUZP or of the other expense's date. |
| A17 | The code, routes, permissions, the entity limit and the translation file say "received document"; the interface says "Výdaje". |
| A18 | The contact form, in the frontend and the admin, has the VAT payer flag; a new contact is a non-payer. |

## 11. Delivery

| Branch | Sections | Criteria |
|---|---|---|
| `ls-received-document-rename` | Expense becomes ReceivedDocument: the context, `expenses` becomes `received_documents`, the permissions `received_document.*`, the entity limit, the routes and `lang/*/received_documents.php`; no product behaviour | A17 |
| `ls-received-document-delete` | 6 (delete through a use case, files deleted after the commit), in the admin until the frontend exists | A13 (without the confirmation text of the frontend) |
| `ls-received-document-attachments` | 4.5 (private disk, the download route, the attachment links of the admin detail) | A11, A12 (attachment links) |
| `ls-received-document-categories` | 5 (categories of the user, default set, archiving, the frontend screen; the admin screen of categories removed); until `ls-received-document-model` adds the lines, the category is on the document, "used" means used by a received document and the admin form offers the owner's active categories | A14 |
| `ls-contact-vat-payer` | 3.2 (the VAT payer flag of a contact in its forms; [PRD: Businesses and contacts](PRD_BUSINESSES_AND_CONTACTS.md) extended) | A18 |
| `ls-received-document-model` | 3 and 4 without the form: the types, the lines, the VAT summary, the dates and both VAT payer flags, the duplicate check; the approval statuses and the payment method removed; the admin read-only; the seeder through the Commands ([Technical design](../design/DESIGN_RECEIVED_DOCUMENTS.md)) | A04, A12, A15; the Domain part of A03, A06, A07, A10 |
| `ls-received-document-list` | 6: the frontend list, detail and delete with the retention warning | A13 |
| `ls-received-document-form` | 4.1: the frontend form for create and edit | A01–A03, A05–A10 |
| `ls-received-document-statistics` | 7 (the chart sums the base by DUZP) | A16 |

The development database is rebuilt with `migrate:fresh --seed`, and `DevelopmentDataSeeder` creates its received documents through the Commands; no migration converts stored expenses. The branches close the step 13 items of [TECH_DEBT](../TECH_DEBT.md): "Status labels are translated in the model" (`ls-received-document-model`), "Expenses are not modelled as received documents" and "Expense amounts that Money cannot read end with a 500" (`ls-received-document-form`), "Deleting an expense bypasses a use case" (`ls-received-document-delete`), "Expense attachments are publicly reachable" and "Expense detail has no attachment links" (`ls-received-document-attachments`), "Expense categories share the expense permissions" (`ls-received-document-categories`) and "Expenses in the revenue chart include VAT" (`ls-received-document-statistics`).
