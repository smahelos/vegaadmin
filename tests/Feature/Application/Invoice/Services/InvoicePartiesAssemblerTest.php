<?php

declare(strict_types=1);

namespace Tests\Feature\Application\Invoice\Services;

use App\Application\Invoice\Commands\CreateInvoice;
use App\Application\Invoice\Commands\UpdateInvoice;
use App\Application\Invoice\DTO\InvoicePartySelection;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\Party\DTO\DocumentParties;
use App\Domain\Party\DTO\DocumentPartyDTO;
use App\Domain\Party\Exceptions\ArchivedReferenceSelectedException;
use App\Domain\Party\Exceptions\BankAccountNotFoundException;
use App\Domain\Party\Exceptions\BusinessNotFoundException;
use App\Domain\Party\Exceptions\ContactIdentityChangedException;
use App\Domain\Party\Exceptions\IncompleteBusinessAddressException;
use App\Domain\Party\ValueObjects\BankAccountId;
use App\Domain\Party\ValueObjects\BusinessId;
use App\Domain\Party\ValueObjects\ContactId;
use App\Domain\Party\ValueObjects\RegistrationNumber;
use App\Domain\Shared\Geography\Enums\Country;
use App\Models\Address;
use App\Models\BankAccount;
use App\Models\Business;
use App\Models\Contact;
use App\Models\IssuedDocument;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsInvoiceInput;
use Tests\Support\BuildsParties;
use Tests\Support\RunsUseCases;
use Tests\TestCase;

/**
 * The parties an invoice copies, asserted through CreateInvoice and UpdateInvoice run by the gate.
 */
final class InvoicePartiesAssemblerTest extends TestCase
{
    use BuildsInvoiceInput;
    use BuildsParties;
    use RunsUseCases;

    private const CUSTOMER_NUMBER = '27082440';

    private const OTHER_NUMBER = '45317054';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = $this->frontendUser();
    }

    #[Test]
    public function a_new_invoice_copies_the_business_and_its_account(): void
    {
        $business = $this->businessWithAddress(['name' => 'Moje firma s.r.o.']);
        $bankAccountFactory = BankAccount::factory();
        $bankAccountFactory = $bankAccountFactory->ownedBy($business);
        $account = $bankAccountFactory->create();

        $parties = $this->create(
            $this->selection($business, account: $account),
        );

        $this->assertSame('Moje firma s.r.o.', $parties->supplier->name);
        $this->assertSame('Brno', $parties->supplier->address?->city);
        $this->assertSame($account->number, $parties->account?->account->number);
        $this->assertSame('Odběratel s.r.o.', $parties->customer->name);
        $this->assertNull($parties->contactId);
    }

    #[Test]
    public function a_stored_invoice_keeps_its_business_copy_until_the_user_reloads_it(): void
    {
        $business = $this->businessWithAddress(['name' => 'Původní název']);
        $this->create(
            $this->selection($business),
        );
        $business->update(['name' => 'Nový název']);

        $kept = $this->update(
            $this->selection($business),
        );
        $reloaded = $this->update(
            $this->selection($business, reloadBusiness: true),
        );

        $this->assertSame('Původní název', $kept->supplier->name);
        $this->assertSame('Nový název', $reloaded->supplier->name);
    }

    #[Test]
    public function an_archived_business_cannot_issue_a_new_invoice(): void
    {
        $business = $this->businessWithAddress();
        $business->update(['archived_at' => now()]);

        $this->expectException(ArchivedReferenceSelectedException::class);

        $this->create(
            $this->selection($business),
        );
    }

    #[Test]
    public function a_business_without_a_complete_address_cannot_issue_an_invoice(): void
    {
        $businessFactory = Business::factory();
        $business = $businessFactory->create(['user_id' => $this->user->id]);

        $this->expectException(IncompleteBusinessAddressException::class);

        $this->create(
            $this->selection($business),
        );
    }

    #[Test]
    public function another_users_business_is_not_found(): void
    {
        $businessFactory = Business::factory();
        $foreign = $businessFactory->create();
        $addressFactory = Address::factory();
        $addressFactory->create(['business_id' => $foreign->id]);

        $this->expectException(BusinessNotFoundException::class);

        $this->create(
            $this->selection($foreign),
        );
    }

    #[Test]
    public function an_account_of_another_business_is_not_found(): void
    {
        $business = $this->businessWithAddress();
        $businessFactory = Business::factory();
        $otherBusiness = $businessFactory->create(['user_id' => $this->user->id]);
        $bankAccountFactory = BankAccount::factory();
        $bankAccountFactory = $bankAccountFactory->ownedBy($otherBusiness);
        $account = $bankAccountFactory->create();

        $this->expectException(BankAccountNotFoundException::class);

        $this->create(
            $this->selection($business, account: $account),
        );
    }

    #[Test]
    public function a_contact_is_not_linked_to_a_customer_with_another_company_number(): void
    {
        $business = $this->businessWithAddress();
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(
            [
                'user_id' => $this->user->id,
                'company_number' => self::OTHER_NUMBER,
            ],
        );

        $this->expectException(ContactIdentityChangedException::class);

        $this->create(
            $this->selection($business, contact: $contact),
        );
    }

    #[Test]
    public function a_one_off_customer_is_saved_to_the_contacts_when_asked(): void
    {
        $business = $this->businessWithAddress();

        $parties = $this->create(
            $this->selection($business, saveCustomerToContacts: true),
        );

        $contactQuery = Contact::query();
        $contactQuery->where('user_id', $this->user->id);
        $contact = $contactQuery->sole();
        $this->assertSame($contact->id, $parties->contactId?->value);
        $this->assertSame('Odběratel s.r.o.', $contact->name);
        $this->assertSame(self::CUSTOMER_NUMBER, $contact->company_number);
    }

    #[Test]
    public function archived_contact_and_account_keep_the_working_documents_copies(): void
    {
        $business = $this->businessWithAddress();
        $bankAccountFactory = BankAccount::factory();
        $bankAccountFactory = $bankAccountFactory->ownedBy($business);
        $account = $bankAccountFactory->create();
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(
            ['user_id' => $this->user->id, 'company_number' => self::CUSTOMER_NUMBER],
        );
        $selection = $this->selection(
            $business,
            account: $account,
            contact: $contact,
        );
        $stored = $this->create($selection);
        $account->update(
            ['archived_at' => now(), 'bank_name' => 'Changed source bank'],
        );
        $contact->update(['archived_at' => now(), 'name' => 'Changed source contact']);

        $kept = $this->update($selection);
        $this->assertEquals($stored->account, $kept->account);
        $this->assertEquals($stored->customer, $kept->customer);
        $this->assertSame($account->id, $kept->bankAccountId?->value);
        $this->assertSame($contact->id, $kept->contactId?->value);
        $this->assertNotNull($account->fresh()->archived_at);
        $this->assertNotNull($contact->fresh()->archived_at);
    }

    #[Test]
    public function a_newly_selected_archived_account_is_refused_even_when_its_business_is_active(): void
    {
        $business = $this->businessWithAddress();
        $bankAccountFactory = BankAccount::factory();
        $bankAccountFactory = $bankAccountFactory->ownedBy($business);
        $account = $bankAccountFactory->create(['archived_at' => now()]);
        $this->expectException(ArchivedReferenceSelectedException::class);
        $this->create(
            $this->selection($business, account: $account),
        );
    }

    #[Test]
    public function a_contact_identity_correction_does_not_require_changing_the_stored_customer(): void
    {
        $business = $this->businessWithAddress();
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(
            ['user_id' => $this->user->id, 'company_number' => self::CUSTOMER_NUMBER],
        );
        $selection = $this->selection($business, contact: $contact);
        $stored = $this->create($selection);
        $contact->update(['company_number' => self::OTHER_NUMBER]);

        $kept = $this->update($selection);

        $this->assertEquals($stored->customer, $kept->customer);
        $this->assertSame($contact->id, $kept->contactId?->value);
        $this->assertSame(self::OTHER_NUMBER, $contact->fresh()->company_number);
    }

    private function create(InvoicePartySelection $parties): DocumentParties
    {
        $invoice = $this->runAs(
            $this->idOf($this->user),
            new CreateInvoice(
                $this->idOf($this->user),
                $this->invoiceWriteData(),
                $parties,
                [],
            ),
        );

        return $invoice->parties;
    }

    /** Updates the only invoice of the user. */
    private function update(InvoicePartySelection $parties): DocumentParties
    {
        $invoiceQuery = IssuedDocument::where('user_id', $this->user->id);
        $invoice = $this->runAs(
            $this->idOf($this->user),
            new UpdateInvoice(
                $this->idOf($this->user),
                InvoiceId::fromInt($invoiceQuery->sole()->id),
                $this->invoiceWriteData(),
                $parties,
                [],
            ),
        );

        return $invoice->parties;
    }

    /**
     * @param  array<string, string>  $attributes
     */
    private function businessWithAddress(array $attributes = []): Business
    {
        $businessFactory = Business::factory();
        $business = $businessFactory->create(['user_id' => $this->user->id, ...$attributes]);
        $addressFactory = Address::factory();
        $addressFactory->create([
            'business_id' => $business->id,
            'city' => 'Brno',
        ]);

        return $business;
    }

    private function selection(
        Business $business,
        ?BankAccount $account = null,
        ?Contact $contact = null,
        bool $saveCustomerToContacts = false,
        bool $reloadBusiness = false,
    ): InvoicePartySelection {
        return new InvoicePartySelection(
            BusinessId::fromInt($business->id),
            $account === null ? null : BankAccountId::fromInt($account->id),
            $contact === null ? null : ContactId::fromInt($contact->id),
            $this->customer(),
            $saveCustomerToContacts,
            $reloadBusiness,
        );
    }

    private function customer(): DocumentPartyDTO
    {
        return new DocumentPartyDTO(
            'Odběratel s.r.o.',
            RegistrationNumber::fromParts(Country::CZ, self::CUSTOMER_NUMBER),
            null,
            $this->brnoAddress(),
            null,
            null,
        );
    }
}
