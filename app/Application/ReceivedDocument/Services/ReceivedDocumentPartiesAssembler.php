<?php

declare(strict_types=1);

namespace App\Application\ReceivedDocument\Services;

use App\Application\Party\Commands\CreateContact;
use App\Application\Shared\UseCase\Actor;
use App\Application\Shared\UseCase\Contracts\AuthorizingUseCaseRunnerInterface;
use App\Domain\Party\Contracts\BankAccountReadRepositoryInterface;
use App\Domain\Party\DTO\ContactWriteData;
use App\Domain\Party\DTO\DocumentAccountDTO;
use App\Domain\Party\DTO\DocumentParties;
use App\Domain\Party\Exceptions\ArchivedReferenceSelectedException;
use App\Domain\Party\Exceptions\BankAccountNotFoundException;
use App\Domain\Party\Services\DocumentBusinessAssembler;
use App\Domain\Party\Services\DocumentCounterpartyAssembler;
use App\Domain\Party\ValueObjects\ContactId;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\ValueObjects\OtherExpense;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;

final class ReceivedDocumentPartiesAssembler
{
    public function __construct(
        private readonly DocumentBusinessAssembler $businesses,
        private readonly DocumentCounterpartyAssembler $counterparties,
        private readonly BankAccountReadRepositoryInterface $accounts,
        private readonly AuthorizingUseCaseRunnerInterface $useCases,
    ) {}

    /**
     * Runs inside the transaction that stores the document: saving the supplier to the contacts creates the contact.
     */
    public function assemble(
        WriteScope $scope,
        ReceivedDocumentWriteData $data,
        ?DocumentParties $stored,
    ): DocumentParties {
        $customer = $this->businesses->assemble(
            $scope->read,
            $data->businessId,
            $stored,
            false,
            false,
        );
        $supplier = $data->supplier;
        $contactId = $data->contactId;
        if ($contactId !== null) {
            $supplier = $this->counterparties->assemble(
                $scope->read,
                $contactId,
                $supplier,
                $stored?->contactId,
                $stored?->supplier,
                // The form loads the contact and stores what it shows, so a linked duplicate keeps the entered details
                false,
            );
        } elseif ($data->saveSupplierToContacts) {
            $contactId = $this->saveToContacts($scope, $data);
        }

        return new DocumentParties(
            $data->businessId,
            $contactId,
            $data->bankAccountId,
            $supplier,
            $customer,
            $this->account(
                $scope->read,
                $data,
                $stored,
            ),
        );
    }

    private function saveToContacts(WriteScope $scope, ReceivedDocumentWriteData $data): ContactId
    {
        $document = $data->document;
        $vatPayer = !$document instanceof OtherExpense && $document->document->supplierVatPayer;
        // Creating a contact is the owner's own action, with its permission and capacity (rules/permissions.md)
        $contact = $this->useCases->run(
            Actor::user($scope->owner),
            new CreateContact(
                $scope->owner,
                new ContactWriteData(
                    $data->supplier->toProfile(),
                    null,
                    $vatPayer,
                ),
            ),
        );

        return $contact->id;
    }

    private function account(
        ReadScope $scope,
        ReceivedDocumentWriteData $data,
        ?DocumentParties $stored,
    ): ?DocumentAccountDTO {
        $id = $data->bankAccountId;
        if ($id === null) {
            return $data->account;
        }
        $account = $this->accounts->findById($id, $scope) ?? throw new BankAccountNotFoundException($id);
        if ($data->contactId === null || $account->owner->contactId?->equals($data->contactId) !== true) {
            throw new BankAccountNotFoundException($id);
        }
        $sameAccount = $stored?->bankAccountId?->equals($id) === true && $stored->contactId?->equals($data->contactId) === true;
        if ($account->isArchived() && !$sameAccount) {
            throw new ArchivedReferenceSelectedException($id);
        }

        return $sameAccount && $stored->account !== null ? $stored->account : DocumentAccountDTO::fromBankAccount($account);
    }
}
