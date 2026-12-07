<?php

declare(strict_types=1);

namespace App\Application\Invoice\Services;

use App\Domain\Party\DTO\DocumentParties;
use App\Domain\Party\DTO\DocumentPartyDTO;
use App\Domain\Party\Exceptions\BusinessNotFoundException;
use App\Domain\Party\Exceptions\IncompleteBusinessAddressException;
use App\Domain\Party\Services\DocumentBusinessAssembler;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;

/**
 * A corrective document keeps the business, the account and the contact link of its invoice (D-050, point 16).
 * The customer is stored as entered; the supplier stays the stored copy until the user reloads the business's
 * current data (a moved seat, a corrected company number).
 */
final class CorrectiveDocumentPartiesAssembler
{
    public function __construct(
        private readonly DocumentBusinessAssembler $businesses,
    ) {}

    /**
     * @param  DocumentParties  $stored  The parties of the invoice, or of the draft being updated
     *
     * @throws BusinessNotFoundException
     * @throws IncompleteBusinessAddressException
     */
    public function assemble(
        ReadScope $scope,
        DocumentParties $stored,
        DocumentPartyDTO $customer,
        bool $reloadBusiness,
    ): DocumentParties {
        $supplier = $this->businesses->assemble(
            $scope,
            $stored->businessId,
            $stored,
            $reloadBusiness,
            true,
        );

        return new DocumentParties(
            businessId: $stored->businessId,
            contactId: $stored->contactId,
            bankAccountId: $stored->bankAccountId,
            supplier: $supplier,
            customer: $customer,
            account: $stored->account,
        );
    }
}
