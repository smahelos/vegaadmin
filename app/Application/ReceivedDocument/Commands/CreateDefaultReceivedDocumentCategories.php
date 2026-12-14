<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Commands;

use App\Application\Shared\UseCase\Access;
use App\Application\Shared\UseCase\Contracts\CommandInterface;
use App\Application\Shared\UseCase\OwnedUseCase;
use App\Domain\User\Enums\Permission;

/**
 * The default categories of a new account, named in the current interface language (PRD_RECEIVED_DOCUMENTS
 * section 5).
 *
 * @implements CommandInterface<null>
 */
final readonly class CreateDefaultReceivedDocumentCategories extends OwnedUseCase implements CommandInterface
{
    public static function access(): Access
    {
        return Access::permission(Permission::RECEIVED_DOCUMENT_CATEGORY_CREATE);
    }
}
