<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Queries;

use App\Application\ReceivedDocument\DTO\ReceivedDocumentAttachmentDTO;
use App\Application\Shared\UseCase\Access;
use App\Application\Shared\UseCase\Contracts\QueryInterface;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\User\Enums\Permission;

/**
 * An attachment of a received document of any owner, for the admin.
 *
 * @implements QueryInterface<ReceivedDocumentAttachmentDTO>
 */
final readonly class GetAnyReceivedDocumentAttachment implements QueryInterface
{
    public function __construct(
        public ReceivedDocumentId $id,
        public string $name,
    ) {}

    public static function access(): Access
    {
        return Access::allOwners(Permission::RECEIVED_DOCUMENT_VIEW);
    }
}
