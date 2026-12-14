<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Support;

use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentCategoryReadRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryDTO;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentCategoryArchivedException;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentCategoryNameTakenException;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentCategoryNotFoundException;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;

final class OwnedReceivedDocumentCategories
{
    public function __construct(
        private readonly ReceivedDocumentCategoryReadRepositoryInterface $categories,
    ) {}

    /**
     * @throws ReceivedDocumentCategoryNotFoundException
     */
    public function get(ReadScope $scope, ReceivedDocumentCategoryId $id): ReceivedDocumentCategoryDTO
    {
        return $this->categories->findById($id, $scope)
            ?? throw new ReceivedDocumentCategoryNotFoundException($id);
    }

    /**
     * A document keeps a category archived after it was stored, but does not newly select one.
     *
     * @throws ReceivedDocumentCategoryNotFoundException
     * @throws ReceivedDocumentCategoryArchivedException
     */
    public function assertSelectable(
        ReadScope $scope,
        ReceivedDocumentCategoryId $selected,
        ?ReceivedDocumentCategoryId $stored,
    ): void {
        $category = $this->get($scope, $selected);
        if ($stored !== null && $stored->equals($selected)) {
            return;
        }
        if ($category->isArchived()) {
            throw new ReceivedDocumentCategoryArchivedException($selected);
        }
    }

    /**
     * The caller holds the owner's lock, so no other category takes the name before the write.
     *
     * @throws ReceivedDocumentCategoryNameTakenException
     */
    public function assertNameFree(
        ReadScope $scope,
        string $name,
        ?ReceivedDocumentCategoryId $renamed,
    ): void {
        $holder = $this->categories->findByName($name, $scope);
        if ($holder === null) {
            return;
        }
        if ($renamed !== null && $holder->id->equals($renamed)) {
            return;
        }

        throw new ReceivedDocumentCategoryNameTakenException($holder->isArchived());
    }
}
