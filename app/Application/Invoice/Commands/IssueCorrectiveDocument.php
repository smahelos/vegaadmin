<?php

declare(strict_types=1);

namespace App\Application\Invoice\Commands;

use App\Application\Shared\UseCase\Access;
use App\Application\Shared\UseCase\Contracts\CallsOutsideDatabaseInterface;
use App\Application\Shared\UseCase\Contracts\CommandInterface;
use App\Application\Shared\UseCase\OwnedUseCase;
use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\ValueObjects\CorrectiveDocumentId;
use App\Domain\Invoice\ValueObjects\InvoiceNumber;
use App\Domain\User\Enums\Permission;
use App\Domain\User\ValueObjects\UserId;
use DateTimeImmutable;

/**
 * Only the owner issues a document (D-050). Issuing writes the PDF file, so the handler opens the transaction.
 * Corrective documents do not count towards the invoice quota.
 *
 * @implements CommandInterface<CorrectiveDocumentDTO>
 */
final readonly class IssueCorrectiveDocument extends OwnedUseCase implements CallsOutsideDatabaseInterface, CommandInterface
{
    public function __construct(
        UserId $owner,
        public CorrectiveDocumentId $id,
        public InvoiceNumber $number,
        public DateTimeImmutable $issueDate,
        public ?DateTimeImmutable $correctionDate,
    ) {
        parent::__construct($owner);
    }

    public static function access(): Access
    {
        return Access::permission(Permission::INVOICE_UPDATE);
    }
}
