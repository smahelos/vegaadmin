<?php

declare(strict_types=1);

namespace App\Infrastructure\Renderers\Invoice;

use App\Application\Invoice\Contracts\InvoicePdfRendererInterface;
use App\Application\Payment\Mappers\QrPaymentMapper;
use App\Domain\Invoice\DTO\PrintableInvoiceDTO;
use App\Domain\Payment\Contracts\QrPaymentServiceInterface;
use App\Domain\Payment\Enums\PaymentMethodCode;
use App\Domain\Shared\Money\Contracts\MoneyFormatterInterface;
use App\Domain\Shared\Number\Contracts\NumberFormatterInterface;
use App\Domain\Shared\Time\Contracts\DateFormatterInterface;
use Barryvdh\DomPDF\Facade\Pdf;
use DateTimeImmutable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;

final class InvoicePdfRenderer implements InvoicePdfRendererInterface
{
    public function __construct(
        private readonly MoneyFormatterInterface $moneyFormatter,
        private readonly QrPaymentServiceInterface $qrPaymentService,
        private readonly QrPaymentMapper $qrPaymentMapper,
        private readonly DateFormatterInterface $dateFormatter,
        private readonly NumberFormatterInterface $numberFormatter,
    ) {}

    public function render(PrintableInvoiceDTO $data, string $locale): string
    {
        $paymentAmountFormatted = $this->moneyFormatter->formatWithCurrencyAfter($data->totalAmount, $locale);
        $totals = $data->totals;
        $vatLinesFormatted = [];
        foreach ($totals->vatLines as $vatLine) {
            $vatLineTotal = $vatLine->total();
            $vatLinesFormatted[] = [
                'rate_formatted' => $this->numberFormatter->format($vatLine->rate, $locale),
                'base_formatted' => $this->moneyFormatter->formatWithCurrencyAfter($vatLine->base, $locale),
                'vat_formatted' => $this->moneyFormatter->formatWithCurrencyAfter($vatLine->vat, $locale),
                'total_formatted' => $this->moneyFormatter->formatWithCurrencyAfter($vatLineTotal, $locale),
            ];
        }

        $invoiceProductsFormatted = [];
        foreach ($data->items as $idx => $item) {
            $invoiceProductsFormatted[$idx] = [
                'name' => $item->name,
                'quantity_formatted' => $this->numberFormatter->format($item->quantity, $locale),
                'unit' => $item->unit->value,
                'price_formatted' => $this->moneyFormatter->formatWithCurrencyAfter($item->price, $locale),
                'tax_rate_formatted' => $this->numberFormatter->format($item->taxRate, $locale),
                'base_formatted' => $this->moneyFormatter->formatWithCurrencyAfter($item->base, $locale),
                'currency' => $data->currency,
            ];
        }

        $qrCode = null;
        $hasQr = false;
        // A draft is no tax document and has no variable symbol to pay with (D-050, point 2); a negative or zero
        // document is refunded or needs nothing, not paid (point 18)
        if (
            $data->qrPayment
            && $data->paymentMethod === PaymentMethodCode::BANK_ACCOUNT
            && $data->account !== null
            && $data->variableSymbol !== null
            && $data->totalAmount->isPositive()
        ) {
            $qrPayload = $this->qrPaymentMapper->fromPrintableInvoice($data);
            $qrCode = $this->qrPaymentService->generateQrCodeBase64($qrPayload);
            $hasQr = !empty($qrCode);
        }

        $logoPath = null;
        if ($data->supplierLogo !== null) {
            $disk = Storage::disk('public');
            if ($disk->exists($data->supplierLogo)) {
                $logoPath = $disk->path($data->supplierLogo);
            }
        }

        $correction = $data->correction;
        $documentTitle = 'invoices.titles.invoice';
        if ($correction !== null) {
            $documentTitle = $data->vatPayer ? 'corrective_documents.titles.tax_document' : 'corrective_documents.titles.document';
        }
        // A corrective document is due only when it raises the price
        $showDue = $correction === null || $data->totalAmount->isPositive();
        $viewData = [
            'invoice' => $data,
            'correction' => $correction,
            'correctionInvoiceDateFormatted' => $this->formatDate($correction?->invoiceIssueDate, $locale),
            'documentTitle' => $documentTitle,
            'detailsTitle' => $correction === null ? 'invoices.sections.invoice_details' : 'corrective_documents.sections.details',
            'taxPointDateLabel' => $correction === null ? 'invoices.fields.tax_point_date' : 'corrective_documents.fields.correction_date',
            'itemsTitle' => $correction === null ? 'invoices.titles.invoice_items' : 'corrective_documents.sections.lines',
            'totalLabel' => $correction === null ? 'invoices.fields.total' : 'corrective_documents.fields.total_difference',
            'refund' => $correction !== null && $data->totalAmount->isNegative(),
            'issueDateFormatted' => $this->formatDate($data->issueDate, $locale),
            'taxPointDateFormatted' => $this->formatDate($data->taxPointDate, $locale),
            'dueDateFormatted' => $this->formatDate($data->dueDate?->date(), $locale),
            'dueDays' => $showDue ? $data->dueIn : null,
            'customer' => $data->customer,
            'supplier' => $data->supplier,
            'accountNumber' => $data->account?->account->number,
            'bankCode' => $data->account?->account->bankCode,
            'bankName' => $data->account?->bankName,
            'iban' => $data->account?->account->iban,
            'swift' => $data->account?->account->swift,
            'logoPath' => $logoPath,
            'paymentMethod' => $data->paymentMethod,
            'qrCode' => $qrCode,
            'hasQrCode' => $hasQr,
            'locale' => $locale,
            'paymentAmountFormatted' => $paymentAmountFormatted,
            'vatLinesFormatted' => $vatLinesFormatted,
            'invoiceProductsFormatted' => $invoiceProductsFormatted,

        ];

        $previousLocale = App::getLocale();
        try {
            App::setLocale($locale);

            $pdf = Pdf::loadView('pdfs.templates.' . $data->template->value, $viewData);

            return $pdf->output();
        } finally {
            App::setLocale($previousLocale);
        }
    }

    private function formatDate(?DateTimeImmutable $date, string $locale): ?string
    {
        if ($date === null) {
            return null;
        }

        return $this->dateFormatter->formatDate($date, $locale);
    }
}
