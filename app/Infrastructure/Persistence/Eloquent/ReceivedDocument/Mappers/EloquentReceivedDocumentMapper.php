<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\ReceivedDocument\Mappers;

use App\Domain\Party\DTO\DocumentParties;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\User\ValueObjects\UserId;
use App\Infrastructure\Persistence\Eloquent\Party\Mappers\EloquentDocumentPartiesMapper;
use App\Models\ReceivedDocument;

final class EloquentReceivedDocumentMapper
{
    public static function toDTO(ReceivedDocument $receivedDocument): ReceivedDocumentDTO
    {
        return new ReceivedDocumentDTO(
            ReceivedDocumentId::fromInt($receivedDocument->id),
            UserId::fromInt($receivedDocument->user_id),
            $receivedDocument->category_id === null ? null : ReceivedDocumentCategoryId::fromInt($receivedDocument->category_id),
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
        return [
            ...EloquentDocumentPartiesMapper::toAttributes($parties),
            'user_id' => $userId->value,
            'date' => $data->date->format('Y-m-d'),
            'amount' => $data->amount->amount,
            'currency' => $data->amount->currency->value,
            'category_id' => $data->categoryId->value,
            'payment_method_id' => $data->paymentMethodId,
            'reference_number' => $data->referenceNumber,
            'description' => $data->description,
            'tax_amount' => $data->taxAmount->amount,
            'tax_included' => $data->taxIncluded,
            'status_id' => $data->statusId,
            'attachments' => $attachments,
        ];
    }
}
