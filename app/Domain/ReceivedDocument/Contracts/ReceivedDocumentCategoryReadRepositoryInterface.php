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
     * The names of the owner's categories among the given ones, archived included; another owner's are left out.
     *
     * @param  list<ReceivedDocumentCategoryId>  $ids
     * @return array<int, string> name by category id
     */
    public function namesById(ReadScope $scope, array $ids): array;

    /**
     * The names of the owner's active categories, the ones a new line can take, by name.
     *
     * @return array<int, string> name by category id
     */
    public function activeNames(ReadScope $scope): array;

    public function isUsed(ReceivedDocumentCategoryId $id, ReadScope $scope): bool;
}
