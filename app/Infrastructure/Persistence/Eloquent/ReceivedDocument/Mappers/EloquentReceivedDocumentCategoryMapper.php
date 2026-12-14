<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\ReceivedDocument\Mappers;

use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryWriteData;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\User\ValueObjects\UserId;
use App\Models\ReceivedDocumentCategory;

final class EloquentReceivedDocumentCategoryMapper
{
    public static function toDTO(ReceivedDocumentCategory $category): ReceivedDocumentCategoryDTO
    {
        return new ReceivedDocumentCategoryDTO(
            ReceivedDocumentCategoryId::fromInt($category->id),
            UserId::fromInt($category->user_id),
            $category->name,
            $category->archived_at,
        );
    }

    /** @return array<string, string> */
    public static function toAttributes(ReceivedDocumentCategoryWriteData $data): array
    {
        return ['name' => $data->name];
    }
}
