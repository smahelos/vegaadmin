<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\Contracts;

use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryDTO;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Pagination\DTO\PageRequest;
use App\Domain\Shared\Pagination\DTO\PaginatedResult;

interface ReceivedDocumentCategoryReadRepositoryInterface
{
    /**
     * Null when the category does not exist or belongs to another owner; archived categories are found.
     */
    public function findById(ReceivedDocumentCategoryId $id, ReadScope $scope): ?ReceivedDocumentCategoryDTO;

    /**
     * Compared as the database compares the unique names, so case and accents do not tell two names apart.
     */
    public function findByName(string $name, ReadScope $scope): ?ReceivedDocumentCategoryDTO;

    /**
     * The owner's active or archived categories, by name in the given direction.
     *
     * @return PaginatedResult<ReceivedDocumentCategoryDTO>
     */
    public function listForOwner(
        ReadScope $scope,
        bool $archived,
        PageRequest $page,
        bool $ascending,
    ): PaginatedResult;

    /**
     * The owner's active categories and the kept one, whose names contain the term, by name.
     *
     * @return list<ReceivedDocumentCategoryDTO>
     */
    public function listSelectable(
        ReadScope $scope,
        ?string $term,
        ?ReceivedDocumentCategoryId $kept,
    ): array;

    public function isUsed(ReceivedDocumentCategoryId $id, ReadScope $scope): bool;
}
