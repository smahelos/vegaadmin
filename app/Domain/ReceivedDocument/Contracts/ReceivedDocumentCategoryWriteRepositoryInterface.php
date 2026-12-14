<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\Contracts;

use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryWriteData;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use DateTimeImmutable;

interface ReceivedDocumentCategoryWriteRepositoryInterface
{
    public function create(WriteScope $scope, ReceivedDocumentCategoryWriteData $data): ReceivedDocumentCategoryDTO;

    public function update(
        ReceivedDocumentCategoryId $id,
        WriteScope $scope,
        ReceivedDocumentCategoryWriteData $data,
    ): ReceivedDocumentCategoryDTO;

    public function archive(
        ReceivedDocumentCategoryId $id,
        WriteScope $scope,
        DateTimeImmutable $archived,
    ): void;

    public function restore(ReceivedDocumentCategoryId $id, WriteScope $scope): void;

    public function delete(ReceivedDocumentCategoryId $id, WriteScope $scope): void;
}
