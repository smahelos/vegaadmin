<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Invoice\Mappers;

use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\DTO\CorrectiveDocumentWriteData;
use App\Domain\Invoice\DTO\CorrectiveLineDTO;
use App\Domain\Invoice\Enums\DocumentType;
use App\Domain\Invoice\Enums\InvoiceTemplate;
use App\Domain\Invoice\ValueObjects\CorrectiveDocumentId;
use App\Domain\Invoice\ValueObjects\DocumentLineId;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\Invoice\ValueObjects\InvoiceNumber;
use App\Domain\Party\DTO\DocumentParties;
use App\Domain\Payment\ValueObjects\PaymentMethodId;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Translation\Enums\Language;
use App\Infrastructure\Persistence\Eloquent\Party\Mappers\EloquentDocumentPartiesMapper;
use App\Models\IssuedDocument;

/**
 * A corrective document is its common row, its row in `corrective_documents` with the corrected invoice, and its
 * lines with their rows in `corrective_document_lines` (D-044).
 */
final class EloquentCorrectiveDocumentMapper
{
    public const RELATIONS = [
        'lines.correction',
        'vatLines',
        'correctiveDocument.invoice',
    ];

    public function __construct(
        private readonly EloquentInvoiceMapper $documents,
    ) {}

    public function toDto(IssuedDocument $model): CorrectiveDocumentDTO
    {
        $lines = [];
        $items = [];
        foreach ($model->lines as $line) {
            $item = $this->documents->toLine($line);
            $correctedLineId = $line->correction?->corrected_line_id;
            $lines[] = new CorrectiveLineDTO(
                $item,
                $correctedLineId === null ? null : DocumentLineId::fromInt($correctedLineId),
            );
            $items[] = $item;
        }
        $issue = $this->documents->toIssue($model);
        $correction = $model->correctiveDocument;
        $invoice = $correction->invoice;
        $paymentMethodId = $model->payment_method_id;

        return new CorrectiveDocumentDTO(
            id: CorrectiveDocumentId::fromInt($model->id),
            invoiceId: InvoiceId::fromInt($invoice->id),
            invoiceNumber: new InvoiceNumber((string) $invoice->number),
            invoiceIssueDate: $invoice->issue_date->toDateTimeImmutable(),
            reason: $correction->reason,
            parties: EloquentDocumentPartiesMapper::toDocumentParties($model),
            constantSymbol: $model->constant_symbol,
            specificSymbol: $model->specific_symbol,
            dueIn: $model->due_in,
            totals: $this->documents->toTotals(
                $model,
                $issue,
                $items,
            ),
            totalAmount: Money::fromString(
                $model->total,
                Currency::from($model->currency),
            ),
            paymentMethodId: $paymentMethodId === null ? null : PaymentMethodId::fromInt($paymentMethodId),
            template: InvoiceTemplate::from($model->template),
            language: Language::from($model->language),
            vatPayer: (bool) $model->is_vat_payer,
            lines: $lines,
            issue: $issue,
        );
    }

    /**
     * The common row; the VAT payer flag of the invoice is stored from the draft on (D-050, point 12).
     *
     * @return array<string, mixed>
     */
    public function toAttributes(
        CorrectiveDocumentWriteData $data,
        DocumentParties $parties,
        Money $total,
    ): array {
        return [
            ...EloquentDocumentPartiesMapper::toAttributes($parties),
            'type' => DocumentType::CORRECTIVE_DOCUMENT->value,
            'constant_symbol' => $data->constantSymbol,
            'specific_symbol' => $data->specificSymbol,
            'due_in' => $data->dueIn,
            'payment_method_id' => $data->paymentMethodId?->value,
            'currency' => $data->currency->value,
            'total' => $total->amount,
            'template' => $data->template->value,
            'language' => $data->language->value,
            'is_vat_payer' => $data->vatPayer,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toCorrectionAttributes(CorrectiveDocumentWriteData $data): array
    {
        return [
            'invoice_id' => $data->invoiceId->value,
            'reason' => $data->reason,
        ];
    }
}
