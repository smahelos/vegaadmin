<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\ReceivedDocument\Repositories;

use App\Domain\Party\DTO\DocumentParties;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentReadRepositoryInterface;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentWriteRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\Shared\Authorization\ValueObjects\AllOwnersScope;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Infrastructure\Persistence\Eloquent\ReceivedDocument\Mappers\EloquentReceivedDocumentMapper;
use App\Models\ReceivedDocument;

final class EloquentReceivedDocumentRepository implements ReceivedDocumentReadRepositoryInterface, ReceivedDocumentWriteRepositoryInterface
{
    public function findById(ReceivedDocumentId $id, ReadScope|AllOwnersScope $scope): ?ReceivedDocumentDTO
    {
        $query = ReceivedDocument::query();
        $query->whereKey($id->value);
        if ($scope instanceof ReadScope) {
            $query->where('user_id', $scope->owner->value);
        }
        $receivedDocument = $query->first();

        return $receivedDocument === null ? null : EloquentReceivedDocumentMapper::toDTO($receivedDocument);
    }

    public function findByIdForUpdate(ReceivedDocumentId $id, WriteScope $scope): ?ReceivedDocumentDTO
    {
        $query = ReceivedDocument::query();
        $query->whereKey($id->value);
        $query->where('user_id', $scope->owner->value);
        $query->lockForUpdate();
        $receivedDocument = $query->first();

        return $receivedDocument === null ? null : EloquentReceivedDocumentMapper::toDTO($receivedDocument);
    }

    public function create(
        WriteScope $scope,
        ReceivedDocumentWriteData $data,
        DocumentParties $parties,
        array $attachments,
    ): ReceivedDocumentDTO {
        return EloquentReceivedDocumentMapper::toDTO(
            ReceivedDocument::create(
                EloquentReceivedDocumentMapper::toAttributes(
                    $scope->owner,
                    $data,
                    $parties,
                    $attachments,
                ),
            ),
        );
    }

    public function update(
        ReceivedDocumentId $id,
        WriteScope $scope,
        ReceivedDocumentWriteData $data,
        DocumentParties $parties,
        array $attachments,
    ): ReceivedDocumentDTO {
        $query = ReceivedDocument::query();
        $query->whereKey($id->value);
        $query->where('user_id', $scope->owner->value);
        // A delete committed meanwhile leaves no row, so the update fails and its new files are discarded
        $query->lockForUpdate();
        $receivedDocument = $query->firstOrFail();
        $receivedDocument->fill(
            EloquentReceivedDocumentMapper::toAttributes(
                $scope->owner,
                $data,
                $parties,
                $attachments,
            ),
        );
        $receivedDocument->save();

        return EloquentReceivedDocumentMapper::toDTO($receivedDocument);
    }

    public function delete(ReceivedDocumentId $id, WriteScope $scope): void
    {
        $query = ReceivedDocument::query();
        $query->whereKey($id->value);
        $query->where('user_id', $scope->owner->value);
        $query->delete();
    }
}
