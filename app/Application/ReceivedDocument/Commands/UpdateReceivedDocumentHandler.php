<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Commands;

use App\Application\ReceivedDocument\Services\ReceivedDocumentPartiesAssembler;
use App\Application\ReceivedDocument\Support\OwnedReceivedDocumentCategories;
use App\Application\ReceivedDocument\Support\ReceivedDocumentAttachments;
use App\Domain\Party\Contracts\ContactReadRepositoryInterface;
use App\Domain\Party\Contracts\DocumentLogoStorageInterface;
use App\Domain\Party\Exceptions\ContactNotFoundException;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentWriteRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentNotFoundException;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentLine;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Database\Contracts\TransactionBoundaryInterface;
use App\Domain\User\Contracts\UserWriteRepositoryInterface;

/**
 * The stored document is read locked inside the transaction: the attachments and the logo copy an update replaces
 * come from the row it overwrites, so two concurrent updates never delete each other's files. Files are removed
 * only after the commit, and a failed save removes only its own new files.
 */
final class UpdateReceivedDocumentHandler
{
    public function __construct(
        private readonly ReceivedDocumentWriteRepositoryInterface $writer,
        private readonly ReceivedDocumentPartiesAssembler $parties,
        private readonly ContactReadRepositoryInterface $contacts,
        private readonly OwnedReceivedDocumentCategories $categories,
        private readonly ReceivedDocumentAttachments $attachments,
        private readonly DocumentLogoStorageInterface $logos,
        private readonly TransactionBoundaryInterface $transactions,
        private readonly UserWriteRepositoryInterface $users,
    ) {}

    /**
     * @throws ReceivedDocumentNotFoundException
     */
    public function handle(UpdateReceivedDocument $command, WriteScope $scope): ReceivedDocumentDTO
    {
        $data = $command->data;
        $contact = null;
        if ($data->contactId !== null) {
            $contact = $this->contacts->findById($data->contactId, $scope->read)
                ?? throw new ContactNotFoundException($data->contactId);
        }

        $uploaded = [];
        $newLogo = null;
        $stored = null;
        $logo = null;
        $saved = false;
        try {
            $uploaded = $this->attachments->store($scope->owner, $data->uploads);
            if ($data->supplierLogo !== null) {
                $newLogo = $this->logos->store($data->supplierLogo);
            } elseif ($contact?->logo !== null) {
                $newLogo = $this->logos->copy($contact->logo);
            }

            $updated = $this->transactions->transaction(
                function () use ($command, $scope, $data, $uploaded, $newLogo, &$stored, &$logo): ReceivedDocumentDTO {
                    // The owner first, as on create, so no category of a line is removed between the check and the write
                    $this->users->lockForUpdate($scope->owner);
                    $stored = $this->writer->findByIdForUpdate($command->id, $scope)
                        ?? throw new ReceivedDocumentNotFoundException('Received document not accessible for user');
                    $this->assertCategories(
                        $scope,
                        $data,
                        $stored,
                    );
                    $logo = $this->keepsLogo($data, $stored) ? $stored->parties->supplierLogo : $newLogo;
                    $parties = $this->parties->assemble(
                        $scope,
                        $data,
                        $stored->parties,
                    );

                    return $this->writer->update(
                        $stored->id,
                        $scope,
                        $data,
                        $parties->withSupplierLogo($logo),
                        [
                            ...array_values(
                                array_diff($stored->attachments, $data->removedAttachments),
                            ),
                            ...$uploaded,
                        ],
                    );
                },
            );
            $saved = true;
        } finally {
            if ($saved && $stored !== null) {
                $this->attachments->delete(
                    array_values(
                        array_intersect($stored->attachments, $data->removedAttachments),
                    ),
                );
                $this->deleteLogo($stored->parties->supplierLogo, $logo);
                $this->deleteLogo($newLogo, $logo);
            } else {
                $this->attachments->delete($uploaded);
                $this->deleteLogo($newLogo, null);
            }
        }

        return $updated;
    }

    /**
     * A category of the stored lines stays selectable even when archived since, on at most as many lines as the stored
     * document had it, so no new line takes it (PRD_RECEIVED_DOCUMENTS 5); any other must be active.
     */
    private function assertCategories(
        WriteScope $scope,
        ReceivedDocumentWriteData $data,
        ReceivedDocumentDTO $stored,
    ): void {
        $kept = array_count_values(
            array_map(
                fn (ReceivedDocumentLine $line): int => $line->categoryId->value,
                $stored->lines(),
            ),
        );
        foreach ($data->lines() as $line) {
            $id = $line->categoryId->value;
            if (($kept[$id] ?? 0) > 0) {
                $kept[$id]--;

                continue;
            }

            $this->categories->assertSelectable($scope->read, $line->categoryId);
        }
    }

    /**
     * The document keeps its copy of the contact's logo while the contact stays and no other logo is uploaded.
     */
    private function keepsLogo(ReceivedDocumentWriteData $data, ReceivedDocumentDTO $stored): bool
    {
        return $data->supplierLogo === null &&
            $data->contactId !== null &&
            $stored->parties->contactId?->equals($data->contactId) === true;
    }

    private function deleteLogo(?string $path, ?string $used): void
    {
        if ($path !== null && $path !== $used) {
            $this->logos->delete($path);
        }
    }
}
