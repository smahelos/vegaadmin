<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Queries;

use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentCategoryReadRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryDTO;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;

final class ListSelectableReceivedDocumentCategoriesHandler
{
    public function __construct(
        private readonly ReceivedDocumentCategoryReadRepositoryInterface $categories,
    ) {}

    /** @return list<ReceivedDocumentCategoryDTO> */
    public function handle(ListSelectableReceivedDocumentCategories $query, ReadScope $scope): array
    {
        return $this->categories->listSelectable(
            $scope,
            $query->term,
            $query->kept,
        );
    }
}
