<?php

declare(strict_types=1);

namespace App\Domain\Invoice\DTO;

use App\Domain\Invoice\Enums\InvoiceTemplate;
use App\Domain\Invoice\Exceptions\InvoiceNotIssuedException;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\Payment\ValueObjects\PaymentMethodId;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Translation\Enums\Language;

/**
 * A corrective document takes over the settings of the invoice it corrects (D-050, point 16); the user enters only
 * the reason, the parties and the differences, which are passed beside it.
 */
final readonly class CorrectiveDocumentWriteData
{
    private function __construct(
        public InvoiceId $invoiceId,
        public string $reason,
        public ?string $constantSymbol,
        public ?string $specificSymbol,
        public int $dueIn,
        public Currency $currency,
        public ?PaymentMethodId $paymentMethodId,
        public InvoiceTemplate $template,
        public Language $language,
        public bool $vatPayer,
    ) {}

    /** @throws InvoiceNotIssuedException when the invoice is a draft */
    public static function forInvoice(InvoiceDTO $invoice, string $reason): self
    {
        $issue = $invoice->issue ?? throw new InvoiceNotIssuedException('Only an issued invoice can be corrected');

        return new self(
            invoiceId: $invoice->id,
            reason: $reason,
            constantSymbol: $invoice->constantSymbol,
            specificSymbol: $invoice->specificSymbol,
            dueIn: $invoice->dueIn,
            currency: $invoice->totalAmount->currency,
            paymentMethodId: $invoice->paymentMethodId,
            template: $invoice->template,
            language: $invoice->language,
            vatPayer: $issue->vatPayer,
        );
    }
}
