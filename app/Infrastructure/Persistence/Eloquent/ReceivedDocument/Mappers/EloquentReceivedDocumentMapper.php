<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\ReceivedDocument\Mappers;

use App\Domain\Party\DTO\DocumentParties;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\Enums\ReceivedDocumentType;
use App\Domain\ReceivedDocument\ValueObjects\OtherExpense;
use App\Domain\ReceivedDocument\ValueObjects\Receipt;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentLine;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedInvoice;
use App\Domain\Shared\Tax\ValueObjects\VatLine;
use App\Domain\User\ValueObjects\UserId;
use App\Infrastructure\Persistence\Eloquent\Party\Mappers\EloquentDocumentPartiesMapper;
use App\Models\ReceivedDocument;
use DateTimeImmutable;

/**
 * Writes the class of the document's type to the common row, its lines and its VAT lines (D-044, point 4), with
 * the columns of the other types NULL.
 */
final class EloquentReceivedDocumentMapper
{
    public static function toDTO(ReceivedDocument $receivedDocument): ReceivedDocumentDTO
    {
        return new ReceivedDocumentDTO(
            ReceivedDocumentId::fromInt($receivedDocument->id),
            UserId::fromInt($receivedDocument->user_id),
            EloquentDocumentPartiesMapper::toDocumentParties($receivedDocument),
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
        $type = match (true) {
            $document instanceof ReceivedInvoice => ReceivedDocumentType::RECEIVED_INVOICE,
            $document instanceof Receipt => ReceivedDocumentType::RECEIPT,
            $document instanceof OtherExpense => ReceivedDocumentType::OTHER_EXPENSE,
        };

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

    private static function date(?DateTimeImmutable $date): ?string
    {
        return $date?->format('Y-m-d');
    }
}
