<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Queries;

use App\Application\ReceivedDocument\DTO\ReceivedDocumentFormDTO;
use App\Application\Shared\UseCase\Access;
use App\Application\Shared\UseCase\Contracts\QueryInterface;
use App\Application\Shared\UseCase\OwnedUseCase;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\User\Enums\Permission;
use App\Domain\User\ValueObjects\UserId;

/**
 * The form of a stored received document.
 *
 * @implements QueryInterface<ReceivedDocumentFormDTO>
 */
final readonly class GetReceivedDocumentForEdit extends OwnedUseCase implements QueryInterface
{
    public function __construct(
        UserId $owner,
        public ReceivedDocumentId $id,
    ) {
        parent::__construct($owner);
    }

    public static function access(): Access
    {
        return Access::permission(Permission::RECEIVED_DOCUMENT_UPDATE);
    }
}
