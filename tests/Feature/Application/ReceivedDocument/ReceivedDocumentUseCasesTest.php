<?php

declare(strict_types=1);

namespace Tests\Feature\Application\ReceivedDocument;

use App\Application\ReceivedDocument\Commands\DeleteReceivedDocument;
use App\Application\Shared\UseCase\Actor;
use App\Application\Shared\UseCase\Contracts\AuthorizingUseCaseRunnerInterface;
use App\Domain\Party\DTO\DocumentAccountDTO;
use App\Domain\Party\Exceptions\ArchivedReferenceSelectedException;
use App\Domain\Party\Exceptions\BankAccountNotFoundException;
use App\Domain\Party\Exceptions\ContactNotFoundException;
use App\Domain\Party\ValueObjects\BankAccountId;
use App\Domain\Party\ValueObjects\ContactId;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentWriteRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentCategoryArchivedException;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentCategoryNotFoundException;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentDuplicateException;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentNotFoundException;
use App\Domain\ReceivedDocument\ValueObjects\OtherExpense;
use App\Domain\ReceivedDocument\ValueObjects\Receipt;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedInvoice;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedTaxDocument;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Tax\ValueObjects\VatLine;
use App\Domain\User\Enums\LimitedEntity;
use App\Domain\User\Enums\Permission;
use App\Domain\User\Exceptions\EntityLimitExceededException;
use App\Domain\User\Exceptions\PermissionDeniedException;
use App\Domain\User\ValueObjects\UserId;
use App\Models\Address;
use App\Models\BankAccount;
use App\Models\Contact;
use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentCategory;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\BuildsBackendUsers;
use Tests\Support\BuildsInvoiceInput;
use Tests\Support\BuildsParties;
use Tests\Support\BuildsReceivedDocuments;
use Tests\Support\RunsUseCases;
use Tests\TestCase;

/**
 * The owner creates received documents in the frontend (D-051, point 9); these tests run the Command as the owner,
 * so they also prove received_document.create on the web guard.
 */
final class ReceivedDocumentUseCasesTest extends TestCase
{
    use BuildsBackendUsers;
    use BuildsInvoiceInput;
    use BuildsParties;
    use BuildsReceivedDocuments;
    use RunsUseCases;

    #[Test]
    public function a_received_invoice_with_vat_stores_its_dates_flags_vat_summary_and_lines(): void
    {
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);
        $category = $this->categoryOf($user);
        $document = new ReceivedInvoice(
            ReceivedTaxDocument::withVat(
                'FV-2026-001',
                new DateTimeImmutable('2026-01-03'),
                new DateTimeImmutable('2026-01-01'),
                new DateTimeImmutable('2026-01-05'),
                [
                    new VatLine(
                        '21',
                        $this->czk('1000.00'),
                        $this->czk('210.00'),
                    ),
                    new VatLine(
                        '12',
                        $this->czk('500.00'),
                        $this->czk('60.00'),
                    ),
                ],
                [
                    $this->receivedDocumentLine(
                        $category,
                        '21',
                        $this->czk('700.00'),
                    ),
                    $this->receivedDocumentLine(
                        $category,
                        '21',
                        $this->czk('300.00'),
                    ),
                    $this->receivedDocumentLine(
                        $category,
                        '12',
                        $this->czk('500.00'),
                    ),
                ],
            ),
            new DateTimeImmutable('2026-01-17'),
        );

        $created = $this->createReceivedDocument(
            $user,
            $this->receivedDocumentData($business, $document),
        );

        $this->assertDatabaseHas(
            'received_documents',
            [
                'id' => $created->id->value,
                'type' => 'received_invoice',
                'number' => 'FV-2026-001',
                'issue_date' => '2026-01-03',
                'tax_point_date' => '2026-01-01',
                'expense_date' => null,
                'received_date' => '2026-01-05',
                'due_date' => '2026-01-17',
                'is_customer_vat_payer' => true,
                'is_supplier_vat_payer' => true,
                'total' => '1770.00',
                'currency' => 'CZK',
            ],
        );
        $stored = ReceivedDocument::findOrFail($created->id->value);
        $vatLineQuery = $stored->vatLines();
        $vatLineQuery->orderBy('rate');
        $vatLines = $vatLineQuery->get(
            [
                'rate',
                'base',
                'vat',
            ],
        );
        $this->assertSame(
            [
                [
                    'rate' => '12.00',
                    'base' => '500.00',
                    'vat' => '60.00',
                ],
                [
                    'rate' => '21.00',
                    'base' => '1000.00',
                    'vat' => '210.00',
                ],
            ],
            $vatLines->toArray(),
        );
        $this->assertDatabaseCount('received_document_lines', 3);
        $this->assertDatabaseHas(
            'received_document_lines',
            [
                'document_id' => $created->id->value,
                'category_id' => $category->value,
                'rate' => '12.00',
                'amount' => '500.00',
            ],
        );
    }

    #[Test]
    public function a_receipt_without_vat_and_an_other_expense_store_only_their_own_columns(): void
    {
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);
        $category = $this->categoryOf($user);
        $total = $this->czk('250.00');
        $receipt = new Receipt(
            ReceivedTaxDocument::withoutVat(
                'UC-17',
                new DateTimeImmutable('2026-02-02'),
                new DateTimeImmutable('2026-02-02'),
                true,
                false,
                $total,
                [$this->receivedDocumentLine(
                    $category,
                    null,
                    $total,
                )],
            ),
        );

        $storedReceipt = $this->createReceivedDocument(
            $user,
            $this->receivedDocumentData($business, $receipt),
        );
        $storedExpense = $this->createReceivedDocument(
            $user,
            $this->receivedDocumentData(
                $business,
                $this->otherExpense($user),
            ),
        );

        $this->assertDatabaseHas(
            'received_documents',
            [
                'id' => $storedReceipt->id->value,
                'type' => 'receipt',
                'number' => 'UC-17',
                'received_date' => null,
                'due_date' => null,
                'is_customer_vat_payer' => true,
                'is_supplier_vat_payer' => false,
                'total' => '250.00',
            ],
        );
        $this->assertDatabaseHas(
            'received_documents',
            [
                'id' => $storedExpense->id->value,
                'type' => 'other_expense',
                'number' => null,
                'issue_date' => null,
                'tax_point_date' => null,
                'expense_date' => '2026-01-15',
                'is_customer_vat_payer' => null,
                'is_supplier_vat_payer' => null,
                'total' => '123.45',
            ],
        );
        $this->assertDatabaseMissing('received_vat_lines', ['document_id' => $storedReceipt->id->value]);
        $this->assertDatabaseHas('received_document_lines', ['document_id' => $storedExpense->id->value, 'rate' => null]);
    }

    #[Test]
    public function a_second_document_with_the_same_supplier_company_number_and_number_is_refused(): void
    {
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);
        $contact = $this->supplierOf($user);
        $first = $this->createReceivedDocument(
            $user,
            $this->receivedDocumentData(
                $business,
                $this->receiptNumbered($user, 'UC-1'),
                ContactId::fromInt($contact->id),
            ),
        );
        $this->createReceivedDocument(
            $user,
            $this->receivedDocumentData(
                $business,
                $this->receiptNumbered($user, 'UC-1'),
            ),
        );

        try {
            $this->createReceivedDocument(
                $user,
                $this->receivedDocumentData(
                    $business,
                    $this->receiptNumbered($user, 'UC-1'),
                    ContactId::fromInt($contact->id),
                ),
            );
            $this->fail('The duplicate received document was stored');
        } catch (ReceivedDocumentDuplicateException) {
            $documentQuery = ReceivedDocument::where('number', 'UC-1');
            $this->assertSame(2, $documentQuery->count());
            $this->assertDatabaseHas('received_documents', ['id' => $first->id->value]);
        }
    }

    #[Test]
    public function the_one_off_supplier_and_its_account_are_stored_with_the_business_as_customer(): void
    {
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);
        $addressQuery = Address::where('business_id', $business->id);
        $addressQuery->delete();

        $created = $this->createReceivedDocument(
            $user,
            $this->receivedDocumentData(
                $business,
                $this->otherExpense($user),
                account: new DocumentAccountDTO($this->czechAccount()->account, null),
            ),
        );

        $this->assertDatabaseHas(
            'received_documents',
            [
                'id' => $created->id->value,
                'business_id' => $business->id,
                'customer_name' => $business->name,
                'customer_street' => null,
                'supplier_name' => 'One-off supplier',
                'account_number' => '2001234561',
            ],
        );
    }

    #[Test]
    public function the_contact_its_account_and_its_logo_are_stored(): void
    {
        Storage::fake('public');
        $disk = Storage::disk('public');
        $disk->put('sources/contact.png', 'contact logo');
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);
        $contact = $this->supplierOf($user);
        $contact->update(['logo' => 'sources/contact.png']);
        $bankAccountFactory = BankAccount::factory();
        $bankAccountFactory = $bankAccountFactory->ownedBy($contact);
        $account = $bankAccountFactory->create();

        $created = $this->createReceivedDocument(
            $user,
            $this->receivedDocumentData(
                $business,
                $this->otherExpense($user),
                ContactId::fromInt($contact->id),
                BankAccountId::fromInt($account->id),
            ),
        );

        $this->assertDatabaseHas(
            'received_documents',
            [
                'id' => $created->id->value,
                'contact_id' => $contact->id,
                'supplier_name' => $contact->name,
                'bank_account_id' => $account->id,
                'account_number' => $account->number,
            ],
        );
        $stored = ReceivedDocument::findOrFail($created->id->value);
        $this->assertStringStartsWith('documents/logos/', $stored->supplier_logo);
        $this->assertSame(
            'contact logo',
            $disk->get($stored->supplier_logo),
        );
    }

    #[Test]
    public function the_account_of_another_contact_is_refused(): void
    {
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);
        $contact = $this->supplierOf($user);
        $bankAccountFactory = BankAccount::factory();
        $bankAccountFactory = $bankAccountFactory->ownedBy(
            $this->supplierOf($user),
        );
        $account = $bankAccountFactory->create();

        $this->expectException(BankAccountNotFoundException::class);

        $this->createReceivedDocument(
            $user,
            $this->receivedDocumentData(
                $business,
                $this->otherExpense($user),
                ContactId::fromInt($contact->id),
                BankAccountId::fromInt($account->id),
            ),
        );
    }

    #[Test]
    public function an_archived_contact_is_refused(): void
    {
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);
        $contact = $this->supplierOf($user);
        $contact->forceFill(['archived_at' => CarbonImmutable::now()]);
        $contact->save();

        $this->expectException(ArchivedReferenceSelectedException::class);

        $this->createReceivedDocument(
            $user,
            $this->receivedDocumentData(
                $business,
                $this->otherExpense($user),
                ContactId::fromInt($contact->id),
            ),
        );
    }

    #[Test]
    public function the_contact_of_another_user_is_refused(): void
    {
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);
        $userFactory = User::factory();
        $contact = $this->supplierOf(
            $userFactory->create(),
        );

        $this->expectException(ContactNotFoundException::class);

        $this->createReceivedDocument(
            $user,
            $this->receivedDocumentData(
                $business,
                $this->otherExpense($user),
                ContactId::fromInt($contact->id),
            ),
        );
    }

    #[Test]
    public function the_category_of_another_user_on_any_line_is_refused(): void
    {
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);
        $userFactory = User::factory();
        $amount = $this->czk('100.00');

        $this->expectException(ReceivedDocumentCategoryNotFoundException::class);

        $this->createReceivedDocument(
            $user,
            $this->receivedDocumentData(
                $business,
                new OtherExpense(
                    new DateTimeImmutable('2026-01-15'),
                    $this->czk('200.00'),
                    [
                        $this->receivedDocumentLine(
                            $this->categoryOf($user),
                            null,
                            $amount,
                        ),
                        $this->receivedDocumentLine(
                            $this->categoryOf(
                                $userFactory->create(),
                            ),
                            null,
                            $amount,
                        ),
                    ],
                ),
            ),
        );
    }

    #[Test]
    public function an_archived_category_is_refused(): void
    {
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);
        $categoryFactory = ReceivedDocumentCategory::factory();
        $category = $categoryFactory->create(
            [
                'user_id' => $user->id,
                'archived_at' => CarbonImmutable::now(),
            ],
        );
        $amount = $this->czk('100.00');

        $this->expectException(ReceivedDocumentCategoryArchivedException::class);

        $this->createReceivedDocument(
            $user,
            $this->receivedDocumentData(
                $business,
                new OtherExpense(
                    new DateTimeImmutable('2026-01-15'),
                    $amount,
                    [
                        $this->receivedDocumentLine(
                            ReceivedDocumentCategoryId::fromInt($category->id),
                            null,
                            $amount,
                        ),
                    ],
                ),
            ),
        );
    }

    #[Test]
    public function the_monthly_quota_counts_received_documents_of_every_type(): void
    {
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);
        $this->limitFrontendUser(LimitedEntity::RECEIVED_DOCUMENT, 2);
        $this->createReceivedDocument(
            $user,
            $this->receivedDocumentData(
                $business,
                $this->otherExpense($user),
            ),
        );
        $this->createReceivedDocument(
            $user,
            $this->receivedDocumentData(
                $business,
                $this->receiptNumbered($user, 'UC-2'),
            ),
        );

        $this->expectException(EntityLimitExceededException::class);

        $this->createReceivedDocument(
            $user,
            $this->receivedDocumentData(
                $business,
                $this->otherExpense($user),
            ),
        );
    }

    #[Test]
    public function attachments_and_the_supplier_logo_are_stored_and_a_failed_save_removes_them(): void
    {
        Storage::fake('documents');
        Storage::fake('public');
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);
        $created = $this->createReceivedDocument(
            $user,
            $this->receivedDocumentData(
                $business,
                $this->otherExpense($user),
                uploads: [$this->incomingFile(
                    'receipt.pdf',
                    'application/pdf',
                    '%PDF-1.4 receipt',
                )],
                supplierLogo: $this->incomingFile(
                    'supplier.png',
                    'image/png',
                    'supplier logo',
                ),
            ),
        );
        $stored = ReceivedDocument::findOrFail($created->id->value);
        $this->assertMatchesRegularExpression(
            '~^' . $user->id . '/received-documents/[0-9a-f-]{36}\.pdf$~',
            $stored->attachments[0],
        );
        $publicDisk = Storage::disk('public');
        $this->assertSame([$stored->supplier_logo], $publicDisk->allFiles());
        $this->mock(
            ReceivedDocumentWriteRepositoryInterface::class,
            function (MockInterface $mock): void {
                $expectation = $mock->shouldReceive('create');
                $expectation->once();
                $expectation->andThrow(
                    new RuntimeException('Persistence failed'),
                );
            },
        );

        try {
            $this->createReceivedDocument(
                $user,
                $this->receivedDocumentData(
                    $business,
                    $this->otherExpense($user),
                    uploads: [$this->incomingFile(
                        'new.pdf',
                        'application/pdf',
                        '%PDF-1.4 new receipt',
                    )],
                    supplierLogo: $this->incomingFile(
                        'new.png',
                        'image/png',
                        'new supplier logo',
                    ),
                ),
            );
            $this->fail('The received document write did not fail');
        } catch (RuntimeException $exception) {
            $this->assertSame('Persistence failed', $exception->getMessage());
        }

        $disk = Storage::disk('documents');
        $this->assertSame($stored->attachments, $disk->allFiles());
        $this->assertSame([$stored->supplier_logo], $publicDisk->allFiles());
    }

    #[Test]
    public function deleting_another_owners_received_document_is_not_found_and_keeps_it(): void
    {
        $owner = $this->frontendUser();
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create();

        try {
            $this->runAs(
                $this->idOf($owner),
                new DeleteReceivedDocument(
                    $this->idOf($owner),
                    ReceivedDocumentId::fromInt($receivedDocument->id),
                ),
            );
            $this->fail('The received document of another owner was deleted');
        } catch (ReceivedDocumentNotFoundException) {
            $this->assertModelExists($receivedDocument);
        }
    }

    #[Test]
    public function an_admin_cannot_delete_a_received_document(): void
    {
        $admin = $this->backendUser(Permission::RECEIVED_DOCUMENT_VIEW);
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create();
        $useCases = $this->app->make(AuthorizingUseCaseRunnerInterface::class);

        try {
            $useCases->run(
                Actor::admin(
                    $this->idOf($admin),
                ),
                new DeleteReceivedDocument(
                    UserId::fromInt($receivedDocument->user_id),
                    ReceivedDocumentId::fromInt($receivedDocument->id),
                ),
            );
            $this->fail('An admin deleted a received document');
        } catch (PermissionDeniedException) {
            $this->assertModelExists($receivedDocument);
        }
    }

    #[Test]
    public function deleting_a_received_document_deletes_its_lines_and_vat_summary(): void
    {
        $owner = $this->frontendUser();
        [$business] = $this->issuerOf($owner);
        $created = $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $business,
                $this->otherExpense($owner),
            ),
        );

        $this->runAs(
            $this->idOf($owner),
            new DeleteReceivedDocument(
                $this->idOf($owner),
                $created->id,
            ),
        );

        $this->assertDatabaseMissing('received_documents', ['id' => $created->id->value]);
        $this->assertDatabaseMissing('received_document_lines', ['document_id' => $created->id->value]);
    }

    #[Test]
    public function a_one_off_supplier_saved_to_the_contacts_becomes_the_documents_contact(): void
    {
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);

        $created = $this->createReceivedDocument(
            $user,
            $this->savingSupplier(
                $this->receivedDocumentData(
                    $business,
                    $this->receiptNumbered($user, 'UC-3'),
                ),
            ),
        );

        $contactQuery = Contact::where('user_id', $user->id);
        $contact = $contactQuery->sole();
        $this->assertSame('One-off supplier', $contact->name);
        $this->assertTrue($contact->is_vat_payer);
        $this->assertTrue(
            $created->parties->contactId?->equals(
                ContactId::fromInt($contact->id),
            ),
        );
    }

    #[Test]
    public function saving_the_supplier_beyond_the_contact_limit_stores_nothing(): void
    {
        $user = $this->frontendUser();
        [$business] = $this->issuerOf($user);
        $this->limitFrontendUser(LimitedEntity::CONTACT, 0);

        try {
            $this->createReceivedDocument(
                $user,
                $this->savingSupplier(
                    $this->receivedDocumentData(
                        $business,
                        $this->otherExpense($user),
                    ),
                ),
            );
            $this->fail('The supplier was saved beyond the contact limit');
        } catch (EntityLimitExceededException $exception) {
            $this->assertSame(LimitedEntity::CONTACT, $exception->entity);
        }

        $this->assertDatabaseMissing('received_documents', ['user_id' => $user->id]);
        $this->assertDatabaseMissing('contacts', ['user_id' => $user->id]);
    }

    private function receiptNumbered(User $owner, string $number): Receipt
    {
        $total = $this->czk('80.00');

        return new Receipt(
            ReceivedTaxDocument::withoutVat(
                $number,
                new DateTimeImmutable('2026-02-02'),
                new DateTimeImmutable('2026-02-02'),
                false,
                true,
                $total,
                [$this->receivedDocumentLine(
                    $this->categoryOf($owner),
                    null,
                    $total,
                )],
            ),
        );
    }

    private function supplierOf(User $owner): Contact
    {
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(['user_id' => $owner->id]);
        $addressFactory = Address::factory();
        $addressFactory->create(['business_id' => null, 'contact_id' => $contact->id]);

        return $contact;
    }

    private function savingSupplier(ReceivedDocumentWriteData $data): ReceivedDocumentWriteData
    {
        return new ReceivedDocumentWriteData(
            $data->businessId,
            null,
            null,
            $data->supplier,
            $data->account,
            $data->document,
            $data->reference,
            $data->note,
            saveSupplierToContacts: true,
        );
    }

    private function czk(string $amount): Money
    {
        return Money::fromString($amount, Currency::CZK);
    }
}
