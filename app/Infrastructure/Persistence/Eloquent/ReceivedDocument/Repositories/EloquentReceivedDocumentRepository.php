<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\ReceivedDocument\Repositories;

use App\Domain\Party\DTO\DocumentParties;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentReadRepositoryInterface;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentWriteRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentDuplicateException;
use App\Domain\ReceivedDocument\ValueObjects\OtherExpense;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\Shared\Authorization\ValueObjects\AllOwnersScope;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Infrastructure\Persistence\Eloquent\ReceivedDocument\Mappers\EloquentReceivedDocumentMapper;
use App\Models\ReceivedDocument;
use Illuminate\Database\UniqueConstraintViolationException;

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

    /**
     * @param  list<string>  $attachments
     *
     * @throws ReceivedDocumentDuplicateException
     */
    public function create(
        WriteScope $scope,
        ReceivedDocumentWriteData $data,
        DocumentParties $parties,
        array $attachments,
    ): ReceivedDocumentDTO {
        $attributes = EloquentReceivedDocumentMapper::toAttributes(
            $scope->owner,
            $data,
            $parties,
            $attachments,
        );
        try {
            $receivedDocument = ReceivedDocument::create($attributes);
        } catch (UniqueConstraintViolationException $e) {
            $document = $data->document;
            $number = $document instanceof OtherExpense ? '' : $document->document->number;

            throw new ReceivedDocumentDuplicateException($number, $e);
        }
        $lines = $receivedDocument->lines();
        foreach ($data->lines() as $line) {
            $lines->create(
                EloquentReceivedDocumentMapper::toLineAttributes($line),
            );
        }
        $vatLines = $receivedDocument->vatLines();
        foreach ($data->vatLines() as $vatLine) {
            $vatLines->create(
                EloquentReceivedDocumentMapper::toVatLineAttributes($vatLine),
            );
        }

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
