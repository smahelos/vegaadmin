<?php

declare(strict_types=1);

namespace App\Application\Invoice\Commands;

use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\Services\CorrectiveDocumentService;
use App\Domain\Party\Contracts\DocumentLogoStorageInterface;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Database\Contracts\TransactionBoundaryInterface;

final class DeleteCorrectiveDocumentHandler
{
    public function __construct(
        private readonly CorrectiveDocumentService $correctiveDocuments,
        private readonly DocumentLogoStorageInterface $logos,
        private readonly TransactionBoundaryInterface $transactions,
    ) {}

    public function handle(DeleteCorrectiveDocument $command, WriteScope $scope): CorrectiveDocumentDTO
    {
        $draft = $this->transactions->transaction(
            fn (): CorrectiveDocumentDTO => $this->correctiveDocuments->deleteDraft($scope, $command->id),
        );
        $logo = $draft->parties->supplierLogo;
        if ($logo !== null) {
            $this->logos->delete($logo);
        }

        return $draft;
    }
}
