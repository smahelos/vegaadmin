<?php

declare(strict_types=1);

namespace App\Application\Invoice\Queries;

use App\Domain\Invoice\Contracts\CorrectiveDocumentReadRepositoryInterface;
use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\Exceptions\CorrectiveDocumentNotFoundException;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;

final class GetCorrectiveDocumentHandler
{
    public function __construct(
        private readonly CorrectiveDocumentReadRepositoryInterface $documents,
    ) {}

    public function handle(GetCorrectiveDocument $query, ReadScope $scope): CorrectiveDocumentDTO
    {
        return $this->documents->findById($query->id, $scope)
            ?? throw new CorrectiveDocumentNotFoundException('Corrective document not accessible for user');
    }
}
