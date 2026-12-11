<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Commands;

use App\Application\ReceivedDocument\Support\ReceivedDocumentAttachments;
use App\Domain\Party\Contracts\DocumentLogoStorageInterface;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentWriteRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentNotFoundException;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Database\Contracts\TransactionBoundaryInterface;

final class DeleteReceivedDocumentHandler
{
    public function __construct(
        private readonly ReceivedDocumentWriteRepositoryInterface $writer,
        private readonly ReceivedDocumentAttachments $attachments,
        private readonly DocumentLogoStorageInterface $logos,
        private readonly TransactionBoundaryInterface $transactions,
    ) {}

    /** @throws ReceivedDocumentNotFoundException */
    public function handle(DeleteReceivedDocument $command, WriteScope $scope): void
    {
        $deleted = $this->transactions->transaction(
            function () use ($command, $scope): ReceivedDocumentDTO {
                $stored = $this->writer->findByIdForUpdate($command->id, $scope)
                    ?? throw new ReceivedDocumentNotFoundException('Received document not accessible for user');
                $this->writer->delete($stored->id, $scope);

                return $stored;
            },
        );
        // A rolled-back delete keeps the files, so they go only after the commit
        $this->attachments->delete($deleted->attachments);
        $logo = $deleted->parties->supplierLogo;
        if ($logo !== null) {
            $this->logos->delete($logo);
        }
    }
}
