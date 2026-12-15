<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Invoice\Mappers;

use App\Domain\Invoice\DTO\CorrectiveLineWriteData;
use App\Domain\Invoice\DTO\InvoiceDTO;
use App\Domain\Invoice\DTO\InvoiceIssue;
use App\Domain\Invoice\DTO\InvoiceProductDTO;
use App\Domain\Invoice\DTO\InvoiceProductWriteData;
use App\Domain\Invoice\DTO\InvoiceWriteData;
use App\Domain\Invoice\Enums\DocumentType;
use App\Domain\Invoice\Enums\InvoiceTemplate;
use App\Domain\Invoice\ValueObjects\DocumentLineId;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\Invoice\ValueObjects\InvoiceNumber;
use App\Domain\Invoice\ValueObjects\InvoiceTotals;
use App\Domain\Invoice\ValueObjects\StoredPdf;
use App\Domain\Party\DTO\DocumentParties;
use App\Domain\Payment\ValueObjects\PaymentMethodId;
use App\Domain\Product\ValueObjects\ProductId;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Tax\ValueObjects\VatLine;
use App\Domain\Shared\Translation\Enums\Language;
use App\Domain\Shared\Unit\Enums\Unit;
use App\Domain\User\ValueObjects\UserId;
use App\Infrastructure\Persistence\Eloquent\Party\Mappers\EloquentDocumentPartiesMapper;
use App\Models\IssuedDocument;
use App\Models\IssuedDocumentLine;

final class EloquentInvoiceMapper
{
    public function toDto(IssuedDocument $model): InvoiceDTO
    {
        $currency = Currency::from($model->currency);
        $items = [];
        foreach ($model->lines as $line) {
            $items[] = $this->toLine($line);
        }
        $paymentMethodId = $model->payment_method_id;
        $issue = $this->toIssue($model);
        $totals = $this->toTotals(
            $model,
            $issue,
            $items,
        );

        return new InvoiceDTO(
            id: InvoiceId::fromInt($model->id),
            parties: EloquentDocumentPartiesMapper::toDocumentParties($model),
            constantSymbol: $model->constant_symbol,
            specificSymbol: $model->specific_symbol,
            dueIn: $model->due_in,
            totals: $totals,
            totalAmount: Money::fromString($model->total, $currency),
            paymentMethodId: $paymentMethodId === null ? null : PaymentMethodId::fromInt($paymentMethodId),
            text: $model->note,
            template: InvoiceTemplate::from($model->template),
            language: Language::from($model->language),
            status: $model->payment_status,
            items: $items,
            issue: $issue,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(
        InvoiceWriteData $data,
        DocumentParties $parties,
        Money $total,
    ): array {
        return [
            ...EloquentDocumentPartiesMapper::toAttributes($parties),
            'type' => DocumentType::INVOICE->value,
            'constant_symbol' => $data->constantSymbol,
            'specific_symbol' => $data->specificSymbol,
            'due_in' => $data->dueIn,
            'payment_method_id' => $data->paymentMethodId->value,
            'currency' => $data->currency->value,
            'total' => $total->amount,
            'note' => $data->text,
            'template' => $data->template->value,
            'language' => $data->language->value,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toIssueAttributes(InvoiceIssue $issue): array
    {
        return [
            'number' => $issue->number->value,
            'issue_date' => $issue->date->format('Y-m-d'),
            'tax_point_date' => $issue->taxPointDate->format('Y-m-d'),
            'issued_at' => $issue->issuedAt,
            'issued_by' => $issue->issuedBy->value,
            'is_vat_payer' => $issue->vatPayer,
            'register_entry' => $issue->registerEntry,
            'is_qr_payment' => $issue->qrPayment,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toPdfAttributes(StoredPdf $pdf): array
    {
        return [
            'pdf_path' => $pdf->path,
            'pdf_hash' => $pdf->hash,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toVatLineAttributes(VatLine $vatLine): array
    {
        return [
            'rate' => $vatLine->rate,
            'base' => $vatLine->base->amount,
            'vat' => $vatLine->vat->amount,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toLineAttributes(InvoiceProductWriteData|CorrectiveLineWriteData $data): array
    {
        return [
            'product_id' => $data->productId?->value,
            'name' => $data->name,
            'quantity' => $data->quantity,
            'unit' => $data->unit->value,
            'category' => $data->category,
            'description' => $data->description,
            'price' => $data->price->amount,
            'currency' => $data->price->currency->value,
            'tax_rate' => $data->taxRate,
            'is_custom_product' => $data->productId === null,
        ];
    }

    /**
     * Issuing fixed the VAT of a payer's document in its VAT lines; a draft and a non-payer's document have none.
     *
     * @param  list<InvoiceProductDTO>  $items
     */
    public function toTotals(
        IssuedDocument $model,
        ?InvoiceIssue $issue,
        array $items,
    ): InvoiceTotals {
        $currency = Currency::from($model->currency);
        if ($issue === null || !$issue->vatPayer) {
            return InvoiceTotals::fromLines($currency, $items);
        }
        $vatLines = [];
        foreach ($model->vatLines as $vatLine) {
            $vatLines[] = new VatLine(
                $vatLine->rate,
                Money::fromString($vatLine->base, $currency),
                Money::fromString($vatLine->vat, $currency),
            );
        }

        return InvoiceTotals::fromVatLines($currency, $vatLines);
    }

    public function toIssue(IssuedDocument $model): ?InvoiceIssue
    {
        $issuedAt = $model->issued_at;
        if ($issuedAt === null) {
            return null;
        }

        return new InvoiceIssue(
            number: new InvoiceNumber((string) $model->number),
            date: $model->issue_date->toDateTimeImmutable(),
            taxPointDate: $model->tax_point_date->toDateTimeImmutable(),
            issuedAt: $issuedAt->toDateTimeImmutable(),
            issuedBy: UserId::fromInt((int) $model->issued_by),
            vatPayer: (bool) $model->is_vat_payer,
            registerEntry: $model->register_entry,
            qrPayment: (bool) $model->is_qr_payment,
            pdf: $this->toPdf($model),
        );
    }

    private function toPdf(IssuedDocument $model): ?StoredPdf
    {
        $path = $model->pdf_path;
        $hash = $model->pdf_hash;
        if ($path === null || $hash === null) {
            return null;
        }

        return new StoredPdf($path, $hash);
    }

    public function toLine(IssuedDocumentLine $line): InvoiceProductDTO
    {
        $currency = Currency::from($line->currency);
        $productId = $line->product_id;

        return new InvoiceProductDTO(
            id: DocumentLineId::fromInt($line->id),
            productId: $productId === null ? null : ProductId::fromInt($productId),
            name: $line->name,
            quantity: $line->quantity,
            unit: Unit::from($line->unit),
            price: Money::fromString($line->price ?? '0', $currency),
            taxRate: $line->tax_rate,
            category: $line->category,
            description: $line->description,
        );
    }
}
