<?php

declare(strict_types=1);

namespace App\Application\Invoice\Queries;

use App\Application\Invoice\DTO\CorrectiveDocumentFormDTO;
use App\Application\Shared\UseCase\Access;
use App\Application\Shared\UseCase\Contracts\QueryInterface;
use App\Application\Shared\UseCase\OwnedUseCase;
use App\Domain\Invoice\ValueObjects\CorrectiveDocumentId;
use App\Domain\User\Enums\Permission;
use App\Domain\User\ValueObjects\UserId;

/**
 * The form of a draft corrective document; an issued one cannot be edited.
 *
 * @implements QueryInterface<CorrectiveDocumentFormDTO>
 */
final readonly class GetCorrectiveDocumentForEdit extends OwnedUseCase implements QueryInterface
{
    public function __construct(
        UserId $owner,
        public CorrectiveDocumentId $id,
    ) {
        parent::__construct($owner);
    }

    public static function access(): Access
    {
        return Access::permission(Permission::INVOICE_UPDATE);
    }
}
