<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Commands;

use App\Application\ReceivedDocument\Services\ReceivedDocumentPartiesAssembler;
use App\Application\ReceivedDocument\Support\OwnedReceivedDocumentCategories;
use App\Application\ReceivedDocument\Support\ReceivedDocumentAttachments;
use App\Domain\Party\Contracts\ContactReadRepositoryInterface;
use App\Domain\Party\Exceptions\ContactNotFoundException;
use App\Domain\Party\Services\DocumentLogoService;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentReadRepositoryInterface;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentWriteRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentNotFoundException;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Database\Contracts\TransactionBoundaryInterface;
use App\Domain\User\Contracts\UserWriteRepositoryInterface;

final class UpdateReceivedDocumentHandler
{
    public function __construct(
        private readonly ReceivedDocumentReadRepositoryInterface $reader,
        private readonly ReceivedDocumentWriteRepositoryInterface $writer,
        private readonly ReceivedDocumentPartiesAssembler $parties,
        private readonly ContactReadRepositoryInterface $contacts,
        private readonly OwnedReceivedDocumentCategories $categories,
        private readonly ReceivedDocumentAttachments $attachments,
        private readonly DocumentLogoService $logos,
        private readonly TransactionBoundaryInterface $transactions,
        private readonly UserWriteRepositoryInterface $users,
    ) {}

    public function handle(UpdateReceivedDocument $command, WriteScope $scope): ReceivedDocumentDTO
    {
        $data = $command->data;
        $stored = $this->reader->findById($command->id, $scope->read)
            ?? throw new ReceivedDocumentNotFoundException('Received document not accessible for user');
        $contact = null;
        if ($data->contactId !== null) {
            $contact = $this->contacts->findById($data->contactId, $scope->read)
                ?? throw new ContactNotFoundException($data->contactId);
        }
        $sameSupplier = $stored->parties->contactId?->value === $data->contactId?->value;
        $keepLogo = $sameSupplier && $data->supplierLogo === null && !$data->removeSupplierLogo;
        $sourceLogo = $data->removeSupplierLogo ? null : $contact?->logo;

        return $this->attachments->saveWithAttachments(
            $scope->owner,
            $stored->attachments,
            $data,
            fn (callable $attachments): ReceivedDocumentDTO => $this->logos->saveWithLogo(
                $stored->parties->supplierLogo,
                $keepLogo,
                $sourceLogo,
                $data->supplierLogo,
                fn (?string $logo): ReceivedDocumentDTO => $this->transactions->transaction(
                    function () use ($scope, $data, $stored, $logo, $attachments): ReceivedDocumentDTO {
                        // The owner's lock keeps the category from being removed between the check and the update
                        $this->users->lockForUpdate($scope->owner);
                        $this->categories->assertSelectable(
                            $scope->read,
                            $data->categoryId,
                            $stored->categoryId,
                        );
                        $parties = $this->parties->assemble(
                            $scope->read,
                            $data,
                            $stored->parties,
                        );
                        $parties = $parties->withSupplierLogo($logo);

                        return $this->writer->update(
                            $stored->id,
                            $scope,
                            $data,
                            $parties,
                            $attachments(),
                        );
                    },
                ),
            ),
        );
    }
}
