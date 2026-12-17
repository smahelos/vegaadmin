# Payment context

Status: maintained map of the code on `main`, last checked 2026-12-16. Start with [the system overview](OVERVIEW.md). How QR codes must work is in `rules/payments.md`. The user's bank accounts belong to Party ([PARTY.md](PARTY.md#entities)); Billex's own subscriptions and their GoPay payments to Subscription ([SUBSCRIPTION.md](SUBSCRIPTION.md)).

The QR payment code on invoices and the reference data of banks and payment methods. The payments of the user's business (bank and cash payments, cash vouchers, matching with documents) come to this context in step 14 ([D-052](../adr/D-052-payments.md)). Composition root: `PaymentServiceProvider`.

## Entities

| Entity | Table | Code |
|---|---|---|
| Payment method | `payment_methods` (reference data) | `App\Models\PaymentMethod`, `PaymentMethodDTO`, `PaymentMethodCode` (the `slug`); port `PaymentMethodDtoReadRepositoryInterface` (`EloquentPaymentMethodDtoRepository`) |
| Bank | `banks` (reference data: bank codes per country) | `App\Models\Bank`, `BankDTO`; port `BankDtoRepository` (`EloquentBankDtoRepository`) |

Values: `BankAccount` (a Czech or Slovak account number with bank code, or an IBAN; `BankAccountProblem` says why one is refused), `QrPaymentDTO`, `PaymentMethodId`, `VariableSymbol`.

Invoices have no payment records yet ("Invoices have no payment records" in [TECH_DEBT](../TECH_DEBT.md)).

## Use cases

None. Reference data written by Backpack through the model: payment methods (`PaymentMethodCrudController`, `payment_method.*`) and banks (`BankCrudController`, `bank.*`).

## QR payments

`QrPaymentServiceInterface` (`QrPaymentService`) turns a `QrPaymentDTO` into a PNG data URL: `QrPaymentProviderFactory::autoDetectProvider()` picks the provider by the country of the account (`CzechQrPaymentProvider`, `SlovakQrPaymentProvider`, `EuropeanQrPaymentProvider` for the other SEPA countries) and, without one, by the currency (EUR European, otherwise Czech); the provider validates the data and builds the string, and `SimpleQrCodeRenderer` (`QrCodeRendererInterface`) renders it. Data the provider refuses gives no QR code. The variable symbol is the invoice number, the account the one stored on the invoice; `QrPaymentMapper` builds the DTO from Invoice's `PrintableInvoiceDTO` (`fromPrintableInvoice()`) or from the guest invoice's data (`fromSnapshot()`).

Callers: Invoice's `InvoicePdfRenderer` (only when an issued document is paid by bank transfer, `PaymentMethodCode::BANK_ACCOUNT`, has an account and a total above zero; a draft, a refund and a zero document get none) and `CreateGuestInvoiceHandler`. The variable symbol is a `VariableSymbol` (one to ten digits); the constant and specific symbols that the invoice prints do not go into the QR code. The invoice notes go in as the message, in ASCII on one line and cut to the format's length (`QrPaymentDTO::asciiMessage()`), with the QR Platba field separator `*` escaped as `%2A`: QR Platba reads ISO-8859-1, which lacks most Czech letters. A new country format is a new provider in `app/Domain/Payment/Providers/QrPayment/` and an entry of the factory.

## Payment methods and banks

- An invoice names its payment method (`payment_method_id`); a received document has none, its payment comes from the matched payments of step 14 ([D-052](../adr/D-052-payments.md)). `PaymentMethodCode::BANK_ACCOUNT` decides whether the invoice needs a bank account (`InvoiceRequest`) and a QR code; Invoice reads the methods through `PaymentMethodDtoReadRepositoryInterface`. Labels are `payment_methods.methods.*` in `lang/*/payment_methods.php`.
- The bank account forms of Party offer the banks of the owner's country through `BankApplicationService` (`ProvidesPartyOptions`); `BankAccountRule` validates the number through `BankAccount`.
- Analytics counts invoices by payment method (`GetPaymentMethods`).

## Events

The context publishes no domain event, and no observer watches its models.
