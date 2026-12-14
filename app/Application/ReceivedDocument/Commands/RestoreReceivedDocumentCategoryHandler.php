<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Commands;

use App\Application\ReceivedDocument\Support\OwnedReceivedDocumentCategories;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentCategoryWriteRepositoryInterface;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;

final class RestoreReceivedDocumentCategoryHandler
{
    public function __construct(
        private readonly OwnedReceivedDocumentCategories $owned,
        private readonly ReceivedDocumentCategoryWriteRepositoryInterface $writer,
    ) {}

    public function handle(RestoreReceivedDocumentCategory $command, WriteScope $scope): void
    {
        $this->owned->get($scope->read, $command->id);
        $this->writer->restore($command->id, $scope);
    }
}
