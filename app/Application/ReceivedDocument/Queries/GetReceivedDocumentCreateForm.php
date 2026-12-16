<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Queries;

use App\Application\ReceivedDocument\DTO\ReceivedDocumentFormDTO;
use App\Application\Shared\UseCase\Access;
use App\Application\Shared\UseCase\Contracts\QueryInterface;
use App\Application\Shared\UseCase\OwnedUseCase;
use App\Domain\User\Enums\Permission;

/**
 * The form of a new received document.
 *
 * @implements QueryInterface<ReceivedDocumentFormDTO>
 */
final readonly class GetReceivedDocumentCreateForm extends OwnedUseCase implements QueryInterface
{
    public static function access(): Access
    {
        return Access::permission(Permission::RECEIVED_DOCUMENT_CREATE);
    }
}
