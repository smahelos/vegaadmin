<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Commands;

use App\Application\ReceivedDocument\Support\OwnedReceivedDocumentCategories;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentCategoryWriteRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryDTO;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentCategoryNameTakenException;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\User\Contracts\UserWriteRepositoryInterface;

/**
 * Renaming reaches the documents that use the category, archived categories included.
 */
final class UpdateReceivedDocumentCategoryHandler
{
    public function __construct(
        private readonly OwnedReceivedDocumentCategories $owned,
        private readonly ReceivedDocumentCategoryWriteRepositoryInterface $writer,
        private readonly UserWriteRepositoryInterface $users,
    ) {}

    /**
     * @throws ReceivedDocumentCategoryNameTakenException
     */
    public function handle(UpdateReceivedDocumentCategory $command, WriteScope $scope): ReceivedDocumentCategoryDTO
    {
        $this->users->lockForUpdate($command->owner);
        $this->owned->get($scope->read, $command->id);
        $this->owned->assertNameFree(
            $scope->read,
            $command->data->name,
            $command->id,
        );

        return $this->writer->update(
            $command->id,
            $scope,
            $command->data,
        );
    }
}
