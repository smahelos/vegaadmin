<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Commands;

use App\Application\Shared\UseCase\Access;
use App\Application\Shared\UseCase\Contracts\CallsOutsideDatabaseInterface;
use App\Application\Shared\UseCase\Contracts\CommandInterface;
use App\Application\Shared\UseCase\OwnedUseCase;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\User\Enums\Permission;
use App\Domain\User\ValueObjects\UserId;

/**
 * The attachments and the copy of the supplier logo are deleted after the commit, so the gate opens no transaction.
 *
 * @implements CommandInterface<null>
 */
final readonly class DeleteReceivedDocument extends OwnedUseCase implements CallsOutsideDatabaseInterface, CommandInterface
{
    public function __construct(
        UserId $owner,
        public ReceivedDocumentId $id,
    ) {
        parent::__construct($owner);
    }

    public static function access(): Access
    {
        return Access::permission(Permission::RECEIVED_DOCUMENT_DELETE);
    }
}
