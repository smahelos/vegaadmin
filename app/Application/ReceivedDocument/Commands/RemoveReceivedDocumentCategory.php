<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Commands;

use App\Application\Shared\UseCase\Access;
use App\Application\Shared\UseCase\Contracts\CommandInterface;
use App\Application\Shared\UseCase\OwnedUseCase;
use App\Domain\ReceivedDocument\Enums\ReceivedDocumentCategoryRemoval;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\User\Enums\Permission;
use App\Domain\User\ValueObjects\UserId;

/** @implements CommandInterface<ReceivedDocumentCategoryRemoval> */
final readonly class RemoveReceivedDocumentCategory extends OwnedUseCase implements CommandInterface
{
    public function __construct(
        UserId $owner,
        public ReceivedDocumentCategoryId $id,
    ) {
        parent::__construct($owner);
    }

    public static function access(): Access
    {
        return Access::permission(Permission::RECEIVED_DOCUMENT_CATEGORY_DELETE);
    }
}
