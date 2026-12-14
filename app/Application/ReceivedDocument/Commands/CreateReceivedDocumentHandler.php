<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Commands;

use App\Application\ReceivedDocument\Services\ReceivedDocumentPartiesAssembler;
use App\Application\ReceivedDocument\Support\OwnedReceivedDocumentCategories;
use App\Application\ReceivedDocument\Support\ReceivedDocumentAttachments;
use App\Domain\Party\Contracts\ContactReadRepositoryInterface;
use App\Domain\Party\Exceptions\ContactNotFoundException;
use App\Domain\Party\Services\DocumentLogoService;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentWriteRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Database\Contracts\TransactionBoundaryInterface;
use App\Domain\User\Enums\LimitedEntity;
use App\Domain\User\Services\EntityLimit;

final class CreateReceivedDocumentHandler
{
    public function __construct(
        private readonly ReceivedDocumentWriteRepositoryInterface $writer,
        private readonly ReceivedDocumentPartiesAssembler $parties,
        private readonly ContactReadRepositoryInterface $contacts,
        private readonly OwnedReceivedDocumentCategories $categories,
        private readonly ReceivedDocumentAttachments $attachments,
        private readonly DocumentLogoService $logos,
        private readonly TransactionBoundaryInterface $transactions,
        private readonly EntityLimit $limits,
    ) {}

    public function handle(CreateReceivedDocument $command, WriteScope $scope): ReceivedDocumentDTO
    {
        $data = $command->data;
        $contact = null;
        if ($data->contactId !== null) {
            $contact = $this->contacts->findById($data->contactId, $scope->read)
                ?? throw new ContactNotFoundException($data->contactId);
        }

        return $this->attachments->saveWithAttachments(
            $scope->owner,
            [],
            $data,
            fn (callable $attachments): ReceivedDocumentDTO => $this->logos->saveWithLogo(
                null,
                false,
                $contact?->logo,
                $data->supplierLogo,
                fn (?string $logo): ReceivedDocumentDTO => $this->transactions->transaction(
                    function () use ($scope, $data, $logo, $attachments): ReceivedDocumentDTO {
                        // Locks the owner, so the category is not removed between the check and the insert
                        $this->limits->assertCanCreate($scope->owner, LimitedEntity::RECEIVED_DOCUMENT);
                        $this->categories->assertSelectable(
                            $scope->read,
                            $data->categoryId,
                            null,
                        );

                        $parties = $this->parties->assemble(
                            $scope->read,
                            $data,
                            null,
                        );
                        $parties = $parties->withSupplierLogo($logo);

                        return $this->writer->create(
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
