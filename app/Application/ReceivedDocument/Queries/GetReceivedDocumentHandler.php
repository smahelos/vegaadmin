<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Queries;

use App\Application\ReceivedDocument\DTO\DetailReceivedDocumentDTO;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentCategoryReadRepositoryInterface;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentReadRepositoryInterface;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentNotFoundException;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentLine;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;

final class GetReceivedDocumentHandler
{
    public function __construct(
        private readonly ReceivedDocumentReadRepositoryInterface $documents,
        private readonly ReceivedDocumentCategoryReadRepositoryInterface $categories,
    ) {}

    public function handle(GetReceivedDocument $query, ReadScope $scope): DetailReceivedDocumentDTO
    {
        $document = $this->documents->findById($query->id, $scope)
            ?? throw new ReceivedDocumentNotFoundException('Received document not accessible for user');
        $categoryIds = array_map(
            fn (ReceivedDocumentLine $line): ReceivedDocumentCategoryId => $line->categoryId,
            $document->lines(),
        );

        return new DetailReceivedDocumentDTO(
            $document,
            $this->categories->namesById($scope, $categoryIds),
        );
    }
}
