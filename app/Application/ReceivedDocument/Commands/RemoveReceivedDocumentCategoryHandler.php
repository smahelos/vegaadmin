<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Commands;

use App\Application\ReceivedDocument\Support\OwnedReceivedDocumentCategories;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentCategoryReadRepositoryInterface;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentCategoryWriteRepositoryInterface;
use App\Domain\ReceivedDocument\Enums\ReceivedDocumentCategoryRemoval;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Time\Contracts\ClockInterface;
use App\Domain\User\Contracts\UserWriteRepositoryInterface;

/**
 * A used category is archived, because its documents keep it; an unused one is deleted (PRD section 5).
 */
final class RemoveReceivedDocumentCategoryHandler
{
    public function __construct(
        private readonly OwnedReceivedDocumentCategories $owned,
        private readonly ReceivedDocumentCategoryReadRepositoryInterface $categories,
        private readonly ReceivedDocumentCategoryWriteRepositoryInterface $writer,
        private readonly UserWriteRepositoryInterface $users,
        private readonly ClockInterface $clock,
    ) {}

    public function handle(RemoveReceivedDocumentCategory $command, WriteScope $scope): ReceivedDocumentCategoryRemoval
    {
        // Creating and updating a received document check its category under the same lock
        $this->users->lockForUpdate($command->owner);
        $category = $this->owned->get($scope->read, $command->id);
        if (!$this->categories->isUsed($command->id, $scope->read)) {
            $this->writer->delete($command->id, $scope);

            return ReceivedDocumentCategoryRemoval::DELETED;
        }
        if (!$category->isArchived()) {
            $this->writer->archive(
                $command->id,
                $scope,
                $this->clock->now(),
            );
        }

        return ReceivedDocumentCategoryRemoval::ARCHIVED;
    }
}
