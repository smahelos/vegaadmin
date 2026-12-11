# D-052: Payments Are Money Movements Matched With Documents

Status: Accepted 2026-12-11
Product specification: [PRD: Payments](../prd/PRD_PAYMENTS.md).
Related: [D-050](D-050-issued-documents.md) (point 18 amended by this decision), [D-051](D-051-received-documents.md) (received documents), [D-044](D-044-document-tables.md) (common and type-specific tables), [D-045](D-045-businesses-and-contacts.md) (businesses and their bank accounts), [D-046](D-046-money-amounts.md) (money), [D-047](D-047-entity-limits.md) (entity limits), steps 13 and 14 of [TECH_DEBT](../TECH_DEBT.md#order-of-work).

The decisions were agreed with the project owner on 2026-12-10 and 2026-12-11, in the review of the step 13 plan widened to payments, cash registers and matching. On 2026-12-11 the owner chose to rename the existing Payment context instead of naming the new one Treasury. The decisions replace the fix of "Invoices have no payment records" recorded in TECH_DEBT on 2026-11-24 (payment records of invoices only, with an amount, a date and a method).

## Context

An invoice is today only pending or paid, set by hand (`SetInvoiceStatus`); a received document has approval statuses and no payment at all. Nothing records how much was paid, when, from which account, or whether a payment settled one document, several, or part of one. A user's money moves on the bank accounts of the business and in cash; a cash payment needs a cash voucher (příjmový pokladní doklad, PPD, or výdajový, VPD) and the cash register a cash book with its balance.

Bank data reaches an application in three ways: the bank's own client API, a statement file, or manual entry. Account access under PSD2 (AISP) needs a licence of the ČNB, which is not realistic for Billex. Moneta Money Bank, the project owner's bank, offers a client token API ("MONETA API", read-only tokens created in the internet banking, said to be valid for 3 months and extended by signing in) and statements in MMB, ABO1 and ABO2, not camt.053; these facts come from integrator pages, not from Moneta's own documentation.

The `payments` table and the Payment context hold the GoPay payments of Billex subscriptions, a different thing from the payments of the user's business.

Billex is not in production; no stored data has to be converted.

## Decision

### Names and contexts

1. **The Payment context holds the payments of the user's business.** The existing Payment context is split: subscriptions, plans, plan features and the gateway (GoPay) become the Subscription context, and its `payments` table becomes `subscription_payments` (the model SubscriptionPayment). The payment methods, the banks and the QR payment stay in Payment, joined by the payments, cash registers, cash vouchers, matching and bank connections below. Subscription payments are never matched with documents. The interface says "Platby" and "Pokladna".

### Payments

2. **A payment is one money movement** on a bank account of an own business or in a cash register, in the table `payments`: the account or the cash register (exactly one, a CHECK), the date, a signed amount (incoming positive, outgoing negative) in the currency of the account or register, the counterparty (name and account number as the bank states them), the variable, constant and specific symbol, the message, and the bank's transaction id when the bank has one. It has no VAT: VAT is on the documents.
3. **A bank account has one source:** manual, a statement import, or the bank's API. A payment of a manual account is entered, edited and deleted by the owner while it is not matched. An account with an import or API source takes no manual payments; its payments come only from the bank, are never edited or deleted, and a repeated download or import stores nothing twice: by the bank's transaction id, or for a statement without one (ABO) by its content (account, date, amount, variable symbol and the order in the statement).
4. **A bank connection** (the source, the API token, the time of the last download) is stored by the Payment context in `bank_connections`, one row per bank account of an own business (primary key = foreign key to the account); the account itself stays in the Party context ([D-045](D-045-businesses-and-contacts.md)). The token uses Laravel's encrypted cast (the `APP_KEY`), is never shown again after it is entered, and is managed with `bank_account.update`. The scheduler downloads the payments of every API account every hour; the owner can download by hand. A token the bank refuses stops the downloads of that account and sends the owner an email asking to renew it. The first API is Moneta's; the first statement format is ABO (GPC) including Moneta's ABO1 and ABO2 variants.

### Cash registers and cash vouchers

5. **A cash register** belongs to an own business and has a name and one currency; a business has any number of them (`cash_registers`). It is archived, not deleted, once it has an issued voucher. Its balance at a date is the sum of its issued vouchers up to that date; it may fall below zero: issuing a VPD that makes it negative only warns, and the register is highlighted.
6. **Every cash payment is a cash voucher.** The voucher is the type-specific table `cash_vouchers` over `payments` (primary key = foreign key to the payment, [D-044](D-044-document-tables.md), point 2): the kind (PPD for income, VPD for expense, following the sign), the number, the purpose, the issue moment and the stored PDF with its hash. These fields are required for a cash payment and have no meaning for a bank payment. The cash book of a register is the list of its issued vouchers with the running balance; the opening balance of a new register is its first PPD, standing alone.
7. **A cash voucher is locked like an issued document** ([D-050](D-050-issued-documents.md), points 1–3, 5 and 8): a draft is fully editable and deleted for good; issuing assigns the number, renders the PDF and stores it with its SHA-256 hash in one transaction on the `documents` disk; an issued voucher is never changed or deleted and is corrected by a reversing voucher of the opposite kind that refers to it. Only its matching stays free after issue (point 10).
8. **Numbering:** one yearly series per cash register and kind, digits only (a 4-digit year and a sequence), with a unique index on the register, the kind and the number; shown with the kind as a prefix ("PPD 2026000001"). Issuing suggests the next number of the year of the issue date; the user may enter another unused one.
9. **A cash voucher carries no VAT.** It records only cash; a tax document is issued only by the Invoice context. A cash sale without an invoice and a cash advance need new issued document types (simplified tax document, tax document for a received payment), which are TECH_DEBT items; the PPD is then matched with them.

### Matching

10. **A payment is matched with documents in allocations,** one table per direction: `issued_document_allocations` (payment, invoice, amount) and `received_document_allocations` (payment, received document, amount), each with required foreign keys. A payment may be split among several documents and a document paid by several payments. An invoice is matched for its whole business case (the invoice with its corrective documents, [D-050](D-050-issued-documents.md), point 18); a corrective document is never matched on its own. Every match can be undone; undoing the matches of an issued cash voucher shows a notice on it that its matching changed after issue.
11. **The rules of a match:** the payment and the document have the same currency (a match across currencies comes with exchange rates, step 16); the sign follows the direction: an invoice with a positive amount owed takes incoming payments, one with a negative amount owed (a refund after a corrective document) outgoing ones, and a received document the other way round; a match never exceeds the rest of the payment or the rest owed of the document. The unmatched rest of a payment stays on it as an overpayment for a later match.
12. **A transfer between own accounts** (a cash deposit to the bank, a withdrawal into a cash register, a transfer between two accounts of the business) is a pair of an outgoing and an incoming payment of the same amount and currency in `transfers` (each payment in at most one transfer). Both count as settled, and neither is income or expense.
13. **Automatic matching:** a downloaded or imported bank payment whose variable symbol points to exactly one document of the same currency that is not fully paid, with an amount equal to the rest owed, is matched automatically. Otherwise Billex offers candidates by variable symbol, amount and counterparty, and the owner confirms.

### Payment state

14. **The payment state is derived and stored** ([D-050](D-050-issued-documents.md), point 18 amended): an invoice and a received document have `payment_status` `pending`, `partially_paid`, `paid` or `overpaid`, recomputed in the transaction that changes an allocation or the total. The signed sum of the allocations is compared with the total (of an invoice: its business case total): none is `pending`, less is `partially_paid`, equal is `paid`, more is `overpaid`. Nobody sets it by hand: `SetInvoiceStatus` and the "Mark as paid" and "Mark as unpaid" actions go away. The amount owed of an invoice is its business case total minus its allocations; of a received document its total minus its allocations. A document becomes overpaid when a corrective document lowers its total below what was paid (or the total of a received document is edited below it); its negative amount owed takes a refund in the opposite direction (point 11: outgoing for an invoice, incoming for a received document), and the document is paid once the refund is matched.
15. **A matched document is not deleted:** a received document with an allocation is unmatched first ([D-051](D-051-received-documents.md), point 10).

### Access and limits

16. **The owner works with payments in the frontend; the admin only reads** the payments, cash registers and vouchers with their PDFs. Permissions `payment.*` (payments, matching and vouchers) and `cash_register.*` on both guards.
17. **No entity limit** applies to payments, vouchers or cash registers ([D-047](D-047-entity-limits.md)). Whether a plan allows a bank API connection or more than one cash register is left to the plan permissions of the subscription plans step.

## Alternatives

| Option | Reason rejected |
|---|---|
| A new context Treasury with a table `movements`, keeping the Payment context as it is | The code would say "movement" where the interface says "Platby", and "payment" would mean a GoPay subscription attempt in one context and a bank movement in the other |
| The subscription context named Billing | "Billing" reads as invoicing, which in Billex is the Invoice context |
| Payment records of invoices only (amount, date, method), as decided on 2026-11-24 | Cannot express one payment for two invoices, a received document, a cash voucher or a match with the bank |
| One `allocations` table with two nullable foreign keys and a CHECK | Integrity rests on the CHECK and every reader branches on the filled key; the same pattern was rejected for VAT lines ([D-051](D-051-received-documents.md), point 3). New document types live in the two document tables, so no third allocation table will follow |
| Transfers as allocations of a payment to another payment | One side holds the row and the other finds it backwards; the equal amounts of both sides cannot be enforced |
| Cash vouchers in their own table apart from payments | The matching and the payment state would read two sources of money; every sum would need a `UNION` |
| Cash voucher fields as nullable columns of `payments` | The fields required for cash would be enforced only by CHECK constraints, for a group of fields that only make sense together ([D-044](D-044-document-tables.md), criteria) |
| An opening balance field of the cash register | The balance would be a field plus the vouchers, and the field could not change after the first voucher; a standing-alone PPD keeps the cash book one list |
| Refusing a VPD that makes the balance negative | The owner prefers a warning: a voucher entered late must not be blocked by an earlier missing one |
| Account access through PSD2 (AISP) | Needs a ČNB licence or a licensed partner |
| Overpayment as `partially_paid` until the refund | Hides that money is owed back to the customer; the list and the filters need the state to find documents waiting for a refund |
| A manual "paid" without a payment | A paid state that no payment explains cannot be checked against the bank or the cash book |
| VAT on a cash voucher | A tax document is issued by the Invoice context; two places issuing tax documents would need two numberings and two locks |

## Consequences

- The work is step 14 of [TECH_DEBT](../TECH_DEBT.md), inserted right after step 13 (the later steps were renumbered on 2026-12-11) and delivered in the branches of [PRD section 11](../prd/PRD_PAYMENTS.md#11-delivery); it takes over "Invoices have no payment records" from the subscription payments step.
- The context split renames `docs/system/PAYMENT.md`, the bounded contexts of `AGENTS.md` and [the system overview](../system/OVERVIEW.md), and the paths of the payments rule (`rules/payments.md`).
- [PRD: Issued documents](../prd/PRD_ISSUED_DOCUMENTS.md) sections 3.3 and 5 change with the payment state: the manual status actions go away, and the amount owed subtracts the allocations.
- New TECH_DEBT items: statistics by payment (cash basis, tax records of sole traders), the camt.053 import, matching across currencies (with exchange rates), other bank APIs (Fio), the issued simplified tax document and the tax document for a received payment, each with its PPD from one form.
- Moneta's own API documentation is checked before the API branch; what this decision says about it comes from integrator pages.
- The decisions that depend on the law are to be confirmed by an accountant before production (step 25): the content of a cash voucher and of the cash book, the reversing voucher, the series per register and kind, and the limit on cash payments.
- Revisit when a payment needs a match across currencies, or when a bank delivers data none of the three sources covers.
