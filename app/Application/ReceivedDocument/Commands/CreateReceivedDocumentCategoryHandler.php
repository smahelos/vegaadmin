<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Commands;

use App\Application\ReceivedDocument\Support\OwnedReceivedDocumentCategories;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentCategoryWriteRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryDTO;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentCategoryNameTakenException;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\User\Contracts\UserWriteRepositoryInterface;

final class CreateReceivedDocumentCategoryHandler
{
    public function __construct(
        private readonly OwnedReceivedDocumentCategories $owned,
        private readonly ReceivedDocumentCategoryWriteRepositoryInterface $writer,
        private readonly UserWriteRepositoryInterface $users,
    ) {}

    /**
     * @throws ReceivedDocumentCategoryNameTakenException
     */
    public function handle(CreateReceivedDocumentCategory $command, WriteScope $scope): ReceivedDocumentCategoryDTO
    {
        $this->users->lockForUpdate($command->owner);
        $this->owned->assertNameFree(
            $scope->read,
            $command->data->name,
            null,
        );

        return $this->writer->create($scope, $command->data);
    }
}
