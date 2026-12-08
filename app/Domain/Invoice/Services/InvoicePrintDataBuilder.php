<?php

declare(strict_types=1);

namespace App\Domain\Invoice\Services;

use App\Domain\Invoice\Contracts\InvoicePrintDataBuilderInterface;
use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\DTO\InvoiceDTO;
use App\Domain\Invoice\DTO\InvoiceProductDTO;
use App\Domain\Invoice\DTO\PrintableCorrectionDTO;
use App\Domain\Invoice\DTO\PrintableInvoiceDTO;
use App\Domain\Invoice\DTO\PrintableInvoiceItemDTO;
use App\Domain\Invoice\ValueObjects\InvoiceDueDate;
use App\Domain\Party\DTO\InvoicingSettings;
use App\Domain\Party\DTO\PartyPrintDTO;
use App\Domain\Payment\Contracts\PaymentMethodDtoReadRepositoryInterface;
use App\Domain\Payment\Enums\PaymentMethodCode;
use App\Domain\Payment\ValueObjects\PaymentMethodId;
use App\Domain\Payment\ValueObjects\VariableSymbol;

/**
 * Builds domain-clean printable data for invoices from InvoiceDTO.
 * No Eloquent, no presentation formatting, no IO.
 */
final class InvoicePrintDataBuilder implements InvoicePrintDataBuilderInterface
{
    public function __construct(
        private readonly PaymentMethodDtoReadRepositoryInterface $paymentMethods,
    ) {}

    public function build(InvoiceDTO $invoice, InvoicingSettings $business): PrintableInvoiceDTO
    {
        $issue = $invoice->issue;
        $items = $this->items($invoice->items);

        $supplier = $invoice->parties->supplier;
        $customer = $invoice->parties->customer;
        $currency = $invoice->totalAmount->currency;
        $dueDate = null;
        if ($issue !== null) {
            $dueDate = InvoiceDueDate::fromIssueDateAndDays($issue->date, $invoice->dueIn);
        }
        $number = $issue?->number->value;

        return new PrintableInvoiceDTO(
            number: $number,
            issueDate: $issue?->date,
            taxPointDate: $issue?->taxPointDate,
            dueDate: $dueDate,
            dueIn: $invoice->dueIn,
            currency: $currency->value,
            template: $invoice->template,
            items: $items,
            totals: $invoice->totals,
            vatPayer: $issue?->vatPayer ?? $business->vatPayer,
            totalAmount: $invoice->totalAmount,
            supplier: PartyPrintDTO::fromDocumentParty($supplier),
            customer: PartyPrintDTO::fromDocumentParty($customer),
            account: $invoice->parties->account,
            supplierLogo: $invoice->parties->supplierLogo,
            variableSymbol: $number === null ? null : new VariableSymbol($number),
            constantSymbol: $invoice->constantSymbol,
            specificSymbol: $invoice->specificSymbol,
            paymentMethod: $this->paymentMethod($invoice->paymentMethodId),
            notes: $invoice->text,
            draft: $issue === null,
            registerEntry: $issue === null ? $business->registerEntry : $issue->registerEntry,
            qrPayment: $issue === null ? $business->qrPayment : $issue->qrPayment,
        );
    }

    /**
     * A corrective document prints only differences, the corrected invoice and the reason, and is paid with the
     * invoice's variable symbol; only a positive one has a due date (D-050, point 18).
     */
    public function buildCorrection(CorrectiveDocumentDTO $document, InvoicingSettings $business): PrintableInvoiceDTO
    {
        $issue = $document->issue;
        $dueDate = null;
        $variableSymbol = null;
        if ($issue !== null) {
            $variableSymbol = new VariableSymbol($document->invoiceNumber->value);
            if ($document->totalAmount->isPositive()) {
                $dueDate = InvoiceDueDate::fromIssueDateAndDays($issue->date, $document->dueIn);
            }
        }
        $parties = $document->parties;

        return new PrintableInvoiceDTO(
            number: $issue?->number->value,
            issueDate: $issue?->date,
            taxPointDate: $issue?->taxPointDate,
            dueDate: $dueDate,
            dueIn: $document->dueIn,
            currency: $document->totalAmount->currency->value,
            template: $document->template,
            items: $this->items($document->items()),
            totals: $document->totals,
            vatPayer: $document->vatPayer,
            totalAmount: $document->totalAmount,
            supplier: PartyPrintDTO::fromDocumentParty($parties->supplier),
            customer: PartyPrintDTO::fromDocumentParty($parties->customer),
            account: $parties->account,
            supplierLogo: $parties->supplierLogo,
            variableSymbol: $variableSymbol,
            constantSymbol: $document->constantSymbol,
            specificSymbol: $document->specificSymbol,
            paymentMethod: $this->paymentMethod($document->paymentMethodId),
            notes: null,
            draft: $issue === null,
            registerEntry: $issue === null ? $business->registerEntry : $issue->registerEntry,
            qrPayment: $issue === null ? $business->qrPayment : $issue->qrPayment,
            correction: new PrintableCorrectionDTO(
                $document->invoiceNumber->value,
                $document->invoiceIssueDate,
                $document->reason,
            ),
        );
    }

    /**
     * @param  list<InvoiceProductDTO>  $lines
     * @return list<PrintableInvoiceItemDTO>
     */
    private function items(array $lines): array
    {
        $items = [];
        foreach ($lines as $line) {
            $items[] = new PrintableInvoiceItemDTO(
                name: $line->name,
                quantity: $line->quantity,
                unit: $line->unit,
                price: $line->price,
                taxRate: $line->taxRate,
                base: $line->base(),
            );
        }

        return $items;
    }

    private function paymentMethod(?PaymentMethodId $id): ?PaymentMethodCode
    {
        if ($id === null) {
            return null;
        }

        return $this->paymentMethods->findById($id)?->code;
    }
}
