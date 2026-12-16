<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\Contracts;

use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentSearch;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\Shared\Authorization\ValueObjects\AllOwnersScope;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Pagination\DTO\PageRequest;
use App\Domain\Shared\Pagination\DTO\PaginatedResult;

interface ReceivedDocumentReadRepositoryInterface
{
    public function findById(ReceivedDocumentId $id, ReadScope|AllOwnersScope $scope): ?ReceivedDocumentDTO;

    /**
     * A page of the owner's documents, newest id first among equal sort values.
     *
     * @return PaginatedResult<ReceivedDocumentDTO>
     */
    public function search(
        ReadScope $scope,
        ReceivedDocumentSearch $search,
        PageRequest $page,
    ): PaginatedResult;
}
