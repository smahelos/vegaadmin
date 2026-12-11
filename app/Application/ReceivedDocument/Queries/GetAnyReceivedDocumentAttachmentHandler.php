<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Queries;

use App\Application\ReceivedDocument\DTO\ReceivedDocumentAttachmentDTO;
use App\Application\ReceivedDocument\Support\ReceivedDocumentAttachments;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentReadRepositoryInterface;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentNotFoundException;
use App\Domain\Shared\Authorization\ValueObjects\AllOwnersScope;

final class GetAnyReceivedDocumentAttachmentHandler
{
    public function __construct(
        private readonly ReceivedDocumentReadRepositoryInterface $documents,
        private readonly ReceivedDocumentAttachments $attachments,
    ) {}

    public function handle(GetAnyReceivedDocumentAttachment $query, AllOwnersScope $scope): ReceivedDocumentAttachmentDTO
    {
        $document = $this->documents->findById($query->id, $scope)
            ?? throw new ReceivedDocumentNotFoundException('Received document not found');

        return $this->attachments->read($document, $query->name);
    }
}
