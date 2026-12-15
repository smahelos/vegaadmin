<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Queries;

use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentReadRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Pagination\DTO\PaginatedResult;

final class ListReceivedDocumentsHandler
{
    public function __construct(
        private readonly ReceivedDocumentReadRepositoryInterface $documents,
    ) {}

    /**
     * @return PaginatedResult<ReceivedDocumentDTO>
     */
    public function handle(ListReceivedDocuments $query, ReadScope $scope): PaginatedResult
    {
        return $this->documents->search(
            $scope,
            $query->search,
            $query->page,
        );
    }
}
