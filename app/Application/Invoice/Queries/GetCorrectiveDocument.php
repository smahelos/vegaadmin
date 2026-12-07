<?php

declare(strict_types=1);

namespace App\Application\Invoice\Queries;

use App\Application\Shared\UseCase\Access;
use App\Application\Shared\UseCase\Contracts\QueryInterface;
use App\Application\Shared\UseCase\OwnedUseCase;
use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\ValueObjects\CorrectiveDocumentId;
use App\Domain\User\Enums\Permission;
use App\Domain\User\ValueObjects\UserId;

/**
 * The detail page of a corrective document.
 *
 * @implements QueryInterface<CorrectiveDocumentDTO>
 */
final readonly class GetCorrectiveDocument extends OwnedUseCase implements QueryInterface
{
    public function __construct(
        UserId $owner,
        public CorrectiveDocumentId $id,
    ) {
        parent::__construct($owner);
    }

    public static function access(): Access
    {
        return Access::permission(Permission::INVOICE_VIEW);
    }
}
