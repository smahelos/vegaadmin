<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Queries;

use App\Application\ReceivedDocument\DTO\ReceivedDocumentFormDTO;
use App\Application\ReceivedDocument\Support\ReceivedDocumentForms;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentReadRepositoryInterface;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentNotFoundException;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;

final class GetReceivedDocumentForEditHandler
{
    public function __construct(
        private readonly ReceivedDocumentReadRepositoryInterface $documents,
        private readonly ReceivedDocumentForms $forms,
    ) {}

    /** @throws ReceivedDocumentNotFoundException */
    public function handle(GetReceivedDocumentForEdit $query, ReadScope $scope): ReceivedDocumentFormDTO
    {
        $document = $this->documents->findById($query->id, $scope)
            ?? throw new ReceivedDocumentNotFoundException('Received document not accessible for user');

        return $this->forms->form($scope, $document);
    }
}
