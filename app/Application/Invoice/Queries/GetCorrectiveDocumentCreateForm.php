<?php

declare(strict_types=1);

namespace App\Application\Invoice\Queries;

use App\Application\Invoice\DTO\CorrectiveDocumentFormDTO;
use App\Application\Shared\UseCase\Access;
use App\Application\Shared\UseCase\Contracts\QueryInterface;
use App\Application\Shared\UseCase\OwnedUseCase;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\User\Enums\Permission;
use App\Domain\User\ValueObjects\UserId;

/**
 * The form of a new corrective document: the current state of the issued invoice.
 *
 * @implements QueryInterface<CorrectiveDocumentFormDTO>
 */
final readonly class GetCorrectiveDocumentCreateForm extends OwnedUseCase implements QueryInterface
{
    public function __construct(
        UserId $owner,
        public InvoiceId $invoiceId,
    ) {
        parent::__construct($owner);
    }

    public static function access(): Access
    {
        return Access::permission(Permission::INVOICE_CREATE);
    }
}
