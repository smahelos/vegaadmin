---
paths:
  - "app/Domain/**"
---

# Domain

Business rules in plain PHP. Allowed dependencies: `architecture.md`.

## Value objects

- A value object validates in its constructor or a named constructor (`fromString()`, `fromInt()`, `fromYearAndSequence()`) and throws a domain exception on invalid input; an instance is always valid.
- Immutable: operations return a new instance (`$a->add($b)`), equality through `equals()`.
- Identifiers are value objects (`InvoiceId`, `UserId`); a raw `int` id crosses into the Domain only at a named constructor.
- A value object that exists is used: wherever its concept is computed or validated, the code goes through it (due date → `InvoiceDueDate`, invoice number → `InvoiceNumber`, amount → `Money`). A value object with no caller is deleted.

## Money and VAT

- Every amount is `Domain\Shared\Money\ValueObjects\Money`: signed decimal string amount plus currency, arithmetic through its methods with an explicit rounding strategy; rounding is symmetric around zero. A value that cannot be negative (a unit price, a QR payment amount, a subscription amount) refuses a negative `Money` itself. Never `float` arithmetic on amounts. An amount enters as a decimal string through `Money::fromString()`.
- Currency codes come from the `Currency` enum.
- VAT and totals are computed in the Domain (`Domain/Shared/Tax`, invoice services) from the line items, with one default tax rule for the whole app. Delivery and views only format `Money` through `MoneyFormatterInterface`.

## Time

- The current time comes from `ClockInterface::now()`, a calendar day (today, an issue date, a due date, the start of a month) from `ClockInterface::today()`, which is in Billex's local time (`app.schedule_timezone`) while stored timestamps stay in UTC; dates are `DateTimeImmutable`. No `new DateTime()`, `time()` or `date()` in the Domain.
- Periods and due dates are value objects (`InvoiceDueDate`), not ad-hoc `+ N days` arithmetic.

## Invoices

- Invoice number: four-digit year followed by the yearly sequence padded to at least four digits, sequence capped at 999999 so the number fits the 10-digit variable symbol of QR payments (`InvoiceNumber`). A draft has none: the number is given at issue, its year is the year of the issue date, and it is unique per user across years and document types (one series, D-050, unique index `(user_id, number)` of `issued_documents`). The next number is derived from the highest existing one of the year through `InvoiceNumber`, never by string ordering.
- An issued invoice is locked: only its payment status changes (D-050); everything else, deleting included, refuses with `InvoiceIssuedException`. A draft is changed and deleted freely. The totals of an issued payer's invoice come from its stored VAT lines (`InvoiceTotals::fromVatLines()`).
- Line items are the source of truth for totals; an invoice's subtotal, VAT and total are derived from them.
- VAT is computed by rate, never per line (`InvoiceTotals`): the VAT of a rate is the unrounded sum of price × quantity of its lines times the rate, rounded once to 2 places half up; the base of the rate is the same sum rounded separately. Subtotal, VAT and total are the sums of the rounded rates. A supplier that is not a VAT payer uses only rate 0 (`InvoiceTotals::forSupplier()`).

## Services and errors

- Domain services are stateless and receive their collaborators as ports. They trust that Application has already checked ownership and permissions (`application.md`).
- Each context throws its own exceptions from `Exceptions/` (`InvoiceNotFoundException`); a domain method never signals failure by returning `false`.
