<?php

declare(strict_types=1);

namespace App\Application\Invoice\Commands;

use App\Application\Shared\UseCase\Access;
use App\Application\Shared\UseCase\Contracts\CallsOutsideDatabaseInterface;
use App\Application\Shared\UseCase\Contracts\CommandInterface;
use App\Application\Shared\UseCase\OwnedUseCase;
use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\DTO\CorrectiveLineWriteData;
use App\Domain\Invoice\ValueObjects\CorrectiveDocumentId;
use App\Domain\Party\DTO\DocumentPartyDTO;
use App\Domain\User\Enums\Permission;
use App\Domain\User\ValueObjects\UserId;

/**
 * Replaces the reason, the parties and the differences of a draft. The supplier logo is copied before the
 * transaction the handler opens.
 *
 * @implements CommandInterface<CorrectiveDocumentDTO>
 */
final readonly class UpdateCorrectiveDocument extends OwnedUseCase implements CallsOutsideDatabaseInterface, CommandInterface
{
    /**
     * @param  array<int, string>  $basis  The quantities of the invoice's current state the form read, by line id
     * @param  array<int, string>  $quantities  The new quantity of the changed lines of the invoice's current state, by line id
     * @param  list<CorrectiveLineWriteData>  $addedLines
     */
    public function __construct(
        UserId $owner,
        public CorrectiveDocumentId $id,
        public string $reason,
        public DocumentPartyDTO $customer,
        public bool $reloadBusiness,
        public array $basis,
        public array $quantities,
        public array $addedLines,
    ) {
        parent::__construct($owner);
    }

    public static function access(): Access
    {
        return Access::permission(Permission::INVOICE_UPDATE);
    }
}
