<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Queries;

use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentCategoryReadRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryDTO;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Pagination\DTO\PaginatedResult;

final class ListReceivedDocumentCategoriesHandler
{
    public function __construct(
        private readonly ReceivedDocumentCategoryReadRepositoryInterface $categories,
    ) {}

    /** @return PaginatedResult<ReceivedDocumentCategoryDTO> */
    public function handle(ListReceivedDocumentCategories $query, ReadScope $scope): PaginatedResult
    {
        return $this->categories->listForOwner(
            $scope,
            $query->archived,
            $query->page,
            $query->ascending,
        );
    }
}
