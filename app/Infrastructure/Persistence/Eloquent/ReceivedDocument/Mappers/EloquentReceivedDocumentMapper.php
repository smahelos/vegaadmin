<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\ReceivedDocument\Mappers;

use App\Domain\Party\DTO\DocumentParties;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\Enums\ReceivedDocumentType;
use App\Domain\ReceivedDocument\ValueObjects\OtherExpense;
use App\Domain\ReceivedDocument\ValueObjects\Receipt;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentLine;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedInvoice;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedTaxDocument;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Tax\ValueObjects\VatLine;
use App\Domain\User\ValueObjects\UserId;
use App\Infrastructure\Persistence\Eloquent\Party\Mappers\EloquentDocumentPartiesMapper;
use App\Models\ReceivedDocument;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use UnexpectedValueException;

/**
 * Writes the class of the document's type to the common row, its lines and its VAT lines (D-044, point 4), with
 * the columns of the other types NULL, and builds it back from them. The repository loads the lines and the VAT
 * lines with the row.
 */
final class EloquentReceivedDocumentMapper
{
    public static function toDTO(ReceivedDocument $receivedDocument): ReceivedDocumentDTO
    {
        return new ReceivedDocumentDTO(
            ReceivedDocumentId::fromInt($receivedDocument->id),
            UserId::fromInt($receivedDocument->user_id),
            EloquentDocumentPartiesMapper::toDocumentParties($receivedDocument),
            self::document($receivedDocument),
            $receivedDocument->reference,
            $receivedDocument->note,
            $receivedDocument->attachments ?? [],
        );
    }

    /**
     * @param  list<string>  $attachments
     * @return array<string, mixed>
     */
    public static function toAttributes(
        UserId $userId,
        ReceivedDocumentWriteData $data,
        DocumentParties $parties,
        array $attachments,
    ): array {
        $document = $data->document;
        $taxDocument = $document instanceof OtherExpense ? null : $document->document;
        $total = $document instanceof OtherExpense ? $document->total : $document->document->total;
        $type = ReceivedDocumentType::of($document);

        return [
            ...EloquentDocumentPartiesMapper::toAttributes($parties),
            'user_id' => $userId->value,
            'type' => $type->value,
            'number' => $taxDocument?->number,
            'reference' => $data->reference,
            'issue_date' => self::date($taxDocument?->issueDate),
            'tax_point_date' => self::date($taxDocument?->taxPointDate),
            'expense_date' => $document instanceof OtherExpense ? self::date($document->date) : null,
            'received_date' => self::date($taxDocument?->receivedDate),
            'due_date' => $document instanceof ReceivedInvoice ? self::date($document->dueDate) : null,
            'is_customer_vat_payer' => $taxDocument?->customerVatPayer,
            'is_supplier_vat_payer' => $taxDocument?->supplierVatPayer,
            'total' => $total->amount,
            'currency' => $total->currency->value,
            'note' => $data->note,
            'attachments' => $attachments,
        ];
    }

    /** @return array<string, mixed> */
    public static function toLineAttributes(ReceivedDocumentLine $line): array
    {
        return [
            'description' => $line->description,
            'category_id' => $line->categoryId->value,
            'is_small_asset' => $line->smallAsset,
            'rate' => $line->rate,
            'amount' => $line->amount->amount,
        ];
    }

    /** @return array<string, mixed> */
    public static function toVatLineAttributes(VatLine $vatLine): array
    {
        return [
            'rate' => $vatLine->rate,
            'base' => $vatLine->base->amount,
            'vat' => $vatLine->vat->amount,
        ];
    }

    /**
     * Built through the constructors of its type, which the stored document passed when it was written; the date of
     * receipt is set exactly on a document with VAT (CHECK `received_documents_received_date`).
     */
    private static function document(ReceivedDocument $row): ReceivedInvoice|Receipt|OtherExpense
    {
        $currency = Currency::from($row->currency);
        $total = Money::fromString($row->total, $currency);
        $lines = [];
        foreach ($row->lines as $line) {
            $rate = $line->rate;
            $lines[] = new ReceivedDocumentLine(
                $line->description,
                ReceivedDocumentCategoryId::fromInt($line->category_id),
                $line->is_small_asset,
                $rate === null ? null : VatLine::normalizedRate($rate),
                Money::fromString($line->amount, $currency),
            );
        }
        if ($row->type === ReceivedDocumentType::OTHER_EXPENSE) {
            return new OtherExpense(
                self::storedDate($row->expense_date),
                $total,
                $lines,
            );
        }

        $number = $row->number ?? '';
        $issueDate = self::storedDate($row->issue_date);
        $taxPointDate = self::storedDate($row->tax_point_date);
        if ($row->received_date === null) {
            $taxDocument = ReceivedTaxDocument::withoutVat(
                $number,
                $issueDate,
                $taxPointDate,
                $row->is_customer_vat_payer === true,
                $row->is_supplier_vat_payer === true,
                $total,
                $lines,
            );
        } else {
            $vatLines = [];
            foreach ($row->vatLines as $vatLine) {
                $vatLines[] = new VatLine(
                    VatLine::normalizedRate($vatLine->rate),
                    Money::fromString($vatLine->base, $currency),
                    Money::fromString($vatLine->vat, $currency),
                );
            }
            $taxDocument = ReceivedTaxDocument::withVat(
                $number,
                $issueDate,
                $taxPointDate,
                $row->received_date->toDateTimeImmutable(),
                $vatLines,
                $lines,
            );
        }
        if ($row->type === ReceivedDocumentType::RECEIPT) {
            return new Receipt($taxDocument);
        }

        return new ReceivedInvoice(
            $taxDocument,
            $row->due_date?->toDateTimeImmutable(),
        );
    }

    /** A date the CHECK constraints of the row's type require. */
    private static function storedDate(?CarbonImmutable $date): DateTimeImmutable
    {
        if ($date === null) {
            throw new UnexpectedValueException('A received document misses a date its type requires');
        }

        return $date->toDateTimeImmutable();
    }

    private static function date(?DateTimeImmutable $date): ?string
    {
        return $date?->format('Y-m-d');
    }
}
