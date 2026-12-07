<?php

declare(strict_types=1);

namespace App\Application\Invoice\Commands;

use App\Application\Invoice\Services\CorrectiveDocumentPartiesAssembler;
use App\Domain\Invoice\Contracts\CorrectiveDocumentReadRepositoryInterface;
use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\Exceptions\CorrectiveDocumentNotFoundException;
use App\Domain\Invoice\Services\CorrectiveDocumentService;
use App\Domain\Party\Contracts\BusinessReadRepositoryInterface;
use App\Domain\Party\Exceptions\BusinessNotFoundException;
use App\Domain\Party\Services\DocumentLogoService;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Database\Contracts\TransactionBoundaryInterface;

/**
 * The draft keeps its logo copy unless the user reloads the business, which copies the business's current one.
 */
final class UpdateCorrectiveDocumentHandler
{
    public function __construct(
        private readonly CorrectiveDocumentService $correctiveDocuments,
        private readonly CorrectiveDocumentReadRepositoryInterface $documents,
        private readonly BusinessReadRepositoryInterface $businesses,
        private readonly CorrectiveDocumentPartiesAssembler $parties,
        private readonly DocumentLogoService $logos,
        private readonly TransactionBoundaryInterface $transactions,
    ) {}

    public function handle(UpdateCorrectiveDocument $command, WriteScope $scope): CorrectiveDocumentDTO
    {
        $stored = $this->documents->findById($command->id, $scope->read)
            ?? throw new CorrectiveDocumentNotFoundException('Corrective document not accessible for user');
        $storedParties = $stored->parties;
        $business = $this->businesses->findById($storedParties->businessId, $scope->read)
            ?? throw new BusinessNotFoundException($storedParties->businessId);

        return $this->logos->saveWithLogo(
            $storedParties->supplierLogo,
            !$command->reloadBusiness,
            $business->logo,
            null,
            fn (?string $logo): CorrectiveDocumentDTO => $this->transactions->transaction(
                function () use ($command, $scope, $storedParties, $logo): CorrectiveDocumentDTO {
                    $parties = $this->parties->assemble(
                        $scope->read,
                        $storedParties,
                        $command->customer,
                        $command->reloadBusiness,
                    );

                    return $this->correctiveDocuments->update(
                        $scope,
                        $command->id,
                        $command->reason,
                        $parties->withSupplierLogo($logo),
                        $command->basis,
                        $command->quantities,
                        $command->addedLines,
                    );
                },
            ),
        );
    }
}
