# PRD: Payments

Date: 2026-12-11. Version: 1.0. Status: approved product specification (project owner, 2026-12-11).
Decision: [D-052](../adr/D-052-payments.md). Related: [D-050](../adr/D-050-issued-documents.md) and [PRD: Issued documents](PRD_ISSUED_DOCUMENTS.md) (invoices, the amount owed), [D-051](../adr/D-051-received-documents.md) and [PRD: Received documents](PRD_RECEIVED_DOCUMENTS.md), [PRD: Businesses and contacts](PRD_BUSINESSES_AND_CONTACTS.md) (businesses and their bank accounts), step 14 of [TECH_DEBT](../TECH_DEBT.md#order-of-work).

The product decisions were agreed with the project owner on 2026-12-10 and 2026-12-11, together with the received documents. Neither the law on cash vouchers nor Moneta's own API documentation was checked; section 9 lists what is confirmed before production or before the API branch.

## 1. Problem and goal

A user's business is paid and pays on its bank accounts and in cash. Today an invoice is only marked paid or unpaid by hand, a received document has no payment at all, nothing records an amount, a date or a partial payment, and a cash payment has no voucher and no cash book.

The goal is that:

- every money movement of the business is a payment on a bank account or in a cash register, entered by hand, imported from a statement or downloaded from the bank;
- a payment settles any number of invoices and received documents, in full or in part, and the payment state of a document follows from its matched payments;
- a cash payment is a cash voucher (PPD, VPD) with a stored PDF, and every cash register has a cash book with its balance.

## 2. Terms

- **Payment**: one money movement on a bank account of an own business or in a cash register. Incoming payments are positive, outgoing negative.
- **Cash register**: a place where a business keeps cash in one currency.
- **Cash voucher**: the document of a cash payment: a PPD (příjmový pokladní doklad) for income, a VPD (výdajový pokladní doklad) for expense.
- **Cash book**: the list of the issued vouchers of a cash register with the running balance.
- **Match**: the assignment of an amount of a payment to an invoice or a received document.
- **Rest of a payment**: its amount minus its matches; an overpayment until it is matched.
- **Amount owed**: of an invoice, its business case total (with its corrective documents) minus its matches; of a received document, its total minus its matches.
- **Overpaid document**: a document whose matched payments exceed its total, typically after a corrective document lowered the total of a paid invoice.
- **Transfer**: an outgoing and an incoming payment between two own accounts or cash registers.
- **Source of a bank account**: manual, statement import, or the bank's API.

## 3. Bank accounts and payments

### 3.1 Source of a bank account

- Every bank account of an own business has a source, manual by default. The owner sets it on the account.
- A manual account takes payments entered by hand.
- An account with the import source takes payments only from statement files; an account with the API source only from the bank's API. Neither takes payments entered by hand.
- The API token is entered once and never shown again; the owner may replace or remove it.

### 3.2 Entering a payment by hand

- A payment of a manual account has the date, the amount with its direction, the counterparty's name and account number, the variable, constant and specific symbol and a message. The currency is the account's.
- The owner edits and deletes a manual payment while it is not matched.

### 3.3 Statement import

- The owner uploads a statement file in the ABO (GPC) format, Moneta's ABO1 and ABO2 included, to an account with the import source.
- The import stores every payment the statement contains and skips those already stored (same account, date, amount, variable symbol and order in the statement); importing the same statement twice stores nothing the second time.
- A statement of another account is refused and nothing is stored.

### 3.4 Bank API

- The first bank is Moneta Money Bank (MONETA API, a read-only token created in the internet banking).
- Payments are downloaded every hour and when the owner asks; a payment with a transaction id already stored is skipped.
- When the bank refuses the token, the downloads of that account stop, the account shows that the token must be renewed, and the owner gets an email.
- Imported and downloaded payments are never edited or deleted.

## 4. Cash registers and cash vouchers

### 4.1 Cash register

- An own business has any number of cash registers, each with a name and one currency (for example CZK, EUR, a second branch).
- A cash register without an issued voucher can be deleted; one with an issued voucher is archived and can be restored. An archived register takes no new vouchers.
- The opening balance of a new register is entered as its first PPD, standing alone, with the purpose "Počáteční stav" prefilled.

### 4.2 Cash voucher

- A cash voucher is a draft first: the cash register, the kind (PPD or VPD), the date, the amount, the counterparty, the purpose and its matches. The purpose is prefilled from the matched documents ("úhrada faktury 2026000012") and can be changed.
- A draft is edited and deleted for good.
- Issuing opens a dialog with the number and the issue date; the number is prefilled with the next number of the register's series of that kind and year, and the user may enter another unused one. Issuing renders the PDF and stores it with its hash; it succeeds completely or not at all, and a used number is a validation error of the number field.
- The number is digits only (year and sequence) and is shown with the kind as a prefix: "PPD 2026000001".
- An issued voucher is never changed and never deleted. An error is corrected by a reversing voucher of the opposite kind and the same amount that refers to the voucher it reverses, then a new voucher if needed.
- A voucher states no VAT.
- Issuing a VPD that makes the balance of the register at its date negative warns, and issues it after a confirmation; a register with a negative balance is highlighted.

### 4.3 Cash book

- The cash book of a register lists its issued vouchers by date and number, with the running balance, for a chosen period; drafts are not listed.
- The register list shows the current balance of each register.

## 5. Matching

### 5.1 Rules

- A payment is matched with invoices and received documents of the same owner and the same currency. A payment can be split among several documents, and a document can be paid by several payments.
- An invoice is matched for its whole business case; corrective documents are not matched on their own.
- An invoice with a positive amount owed takes incoming payments, one with a negative amount owed (a refund) outgoing payments; a received document takes outgoing payments, and incoming ones when its amount is negative.
- A match never exceeds the rest of the payment or the amount owed of the document; the rest of a payment stays on it for a later match.
- Every match can be undone. Undoing or adding a match of an issued cash voucher shows a notice on the voucher that its matching changed after issue.

### 5.2 Automatic matching and candidates

- A downloaded or imported payment whose variable symbol points to exactly one document of the same currency that is not fully paid, and whose amount equals the amount owed of that document, is matched automatically.
- For every other payment the owner sees candidates found by the variable symbol, the amount and the counterparty, and confirms a match.
- Manual payments and cash vouchers are matched by the owner, with the same candidates.

### 5.3 Transfers

- The owner pairs an outgoing and an incoming payment of the same amount and currency between two own accounts or cash registers as a transfer (a cash deposit, a withdrawal into a register, a transfer between accounts). A payment is in at most one transfer.
- Both payments of a transfer count as settled; neither is income or expense.
- A transfer can be undone.

## 6. Payment state of documents

- An invoice and a received document are unpaid (`pending`), partially paid (`partially_paid`), paid (`paid`) or overpaid (`overpaid`, "Přeplaceno"), derived from the signed sum of their matches against their total (an invoice: its business case total) and stored together with every change of a match or of the total.
- An overpaid document has a negative amount owed: an invoice takes an outgoing refund to the customer, a received document an incoming refund from the supplier, and the document is paid once the refund is matched. The invoice list filters by every state.
- Nobody sets the state by hand: "Mark as paid" and "Mark as unpaid" on the invoice detail go away ([PRD: Issued documents](PRD_ISSUED_DOCUMENTS.md), section 3.3, changes).
- The amount owed on the invoice detail, the reminders and the overdue count subtract the matches ([PRD: Issued documents](PRD_ISSUED_DOCUMENTS.md), section 5, changes).
- A received document with a match is unmatched before it can be deleted.
- The detail of a document lists its matched payments; the detail of a payment lists its matched documents and its rest.

## 7. Admin, permissions and limits

- The owner works with payments, cash registers and vouchers in the frontend. The admin shows them read-only, with the PDFs of issued vouchers.
- The permissions are `payment.*` (payments, matches, transfers and vouchers) and `cash_register.*`; the bank connection is set with `bank_account.update`.
- No entity limit applies to payments, vouchers or cash registers. Plan permissions for a bank API connection or more cash registers are decided with the subscription plans step.

## 8. Exclusions

- Matching across currencies (with exchange rates, step 16).
- Bank APIs other than Moneta's (Fio and others), the camt.053 import and the other Moneta formats (MMB, CSV, XML).
- Account access through PSD2.
- Statistics by payment (cash basis).
- VAT on cash vouchers; the issued simplified tax document and the tax document for a received payment, and creating one together with its PPD.
- Bank account balances from the bank.
- Subscription payments (GoPay) are never matched with documents.

## 9. Points to confirm

Before production (step 25), with an accountant:

- the content of a cash voucher and of the cash book, for accounting and for tax records;
- one yearly series per cash register and kind, and the reversing voucher as the correction of an issued one;
- whether Billex warns about the legal limit on cash payments (zákon č. 254/2004 Sb., not checked);
- the retention of cash vouchers.

Before the API branch: Moneta's own documentation of the MONETA API (token life, data of a transaction, the transaction id, limits of calls).

## 10. Acceptance criteria

| ID | Criterion |
|---|---|
| A01 | The subscription payments are in the Subscription context and `subscription_payments`; the Payment context holds the payments of the business; the interface says "Platby" and "Pokladna". |
| A02 | The owner enters, edits and deletes a payment of a manual account; a matched payment cannot be edited or deleted. |
| A03 | An account with the import or API source refuses a payment entered by hand; its payments cannot be edited or deleted. |
| A04 | Importing an ABO statement (ABO1 and ABO2 variants) stores its payments; importing it again stores nothing; a statement of another account is refused. |
| A05 | The API token is stored encrypted and never shown; downloads run every hour and on request and skip known transaction ids; a refused token stops the downloads, marks the account and sends the owner an email. |
| A06 | A cash register has a name and one currency; one with an issued voucher is archived instead of deleted, and an archived one takes no new voucher. |
| A07 | A draft voucher is edited and deleted; issuing suggests the next number of the register's series of its kind and year, refuses a used number as a validation error, and stores the PDF with its hash, or nothing. |
| A08 | An issued voucher cannot be changed or deleted; a reversing voucher of the opposite kind refers to it. |
| A09 | The voucher number is shown as "PPD 2026000001" or "VPD 2026000001"; the series of PPD and VPD and of different registers are independent. |
| A10 | Issuing a VPD that makes the balance negative warns and issues after a confirmation; the register is highlighted. |
| A11 | The cash book lists issued vouchers with the running balance; the opening balance is a standing-alone PPD. |
| A12 | A payment is split among several documents and a document paid by several payments; a match in another currency, against the direction, or above the rest of the payment or the amount owed is refused. |
| A13 | An imported or downloaded payment whose variable symbol points to exactly one document not fully paid, with an amount equal to its amount owed, is matched automatically; other payments get candidates that the owner confirms. |
| A14 | Every match can be undone; a change of the matching of an issued voucher shows a notice on it. |
| A15 | A transfer pairs an outgoing and an incoming payment of the same amount and currency; both count as settled and neither as income or expense. |
| A16 | The payment state of an invoice and a received document follows from its matches (`pending`, `partially_paid`, `paid`, `overpaid`) and changes in the same transaction as the match or the total; a corrective document that lowers the total of a paid invoice makes it overpaid, and a matched refund makes it paid; there is no manual status action. |
| A17 | The amount owed, the reminders and the overdue count of invoices subtract the matches. |
| A18 | A received document with a match cannot be deleted until it is unmatched. |
| A19 | The admin shows payments, cash registers and vouchers read-only, with the voucher PDFs. |

## 11. Delivery

| Branch | Sections | Criteria |
|---|---|---|
| `ls-subscription-context` | The subscriptions, plans and GoPay move from Payment to Subscription, `payments` becomes `subscription_payments`; no product behaviour | A01 (code part) |
| `ls-payments` | 3.1 (manual source), 3.2, 5.1, 6, 7: payments of manual accounts, matches with invoices and received documents, the derived payment state, the manual status actions removed, the admin read-only | A01, A02, A12, A14 (without vouchers), A16–A19 |
| `ls-cash-registers` | 4, 5.1 (matches of vouchers): cash registers, vouchers with numbering, PDF and hash, the cash book, reversing vouchers | A06–A11, A14 |
| `ls-transfers` | 5.3 | A15 |
| `ls-statement-import` | 3.1 (import source), 3.3, 5.2 | A03, A04, A13 |
| `ls-moneta-api` | 3.1 (API source), 3.4 | A03, A05 |

The development database is rebuilt with `migrate:fresh --seed`; `DevelopmentDataSeeder` creates cash registers, vouchers, payments and matches through the Commands. `ls-payments` closes "Invoices have no payment records" of [TECH_DEBT](../TECH_DEBT.md) and changes [PRD: Issued documents](PRD_ISSUED_DOCUMENTS.md) sections 3.3 and 5.
