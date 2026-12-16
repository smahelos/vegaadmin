<?php

declare(strict_types=1);

namespace Tests\Feature\Application\ReceivedDocument;

use App\Application\ReceivedDocument\Commands\UpdateReceivedDocument;
use App\Domain\Party\ValueObjects\ContactId;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentAttachmentStorageInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentCategoryArchivedException;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentNotFoundException;
use App\Domain\ReceivedDocument\ValueObjects\OtherExpense;
use App\Domain\Shared\File\DTO\IncomingFile;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\User\ValueObjects\UserId;
use App\Infrastructure\Storage\ReceivedDocument\PrivateReceivedDocumentAttachmentStorage;
use App\Models\Address;
use App\Models\Contact;
use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentCategory;
use App\Models\User;
use Closure;
use DateTimeImmutable;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsInvoiceInput;
use Tests\Support\BuildsParties;
use Tests\Support\BuildsReceivedDocuments;
use Tests\Support\RunsUseCases;
use Tests\TestCase;

/** The owner changes a received document: its type, lines, parties and attachments (PRD_RECEIVED_DOCUMENTS section 6). */
final class UpdateReceivedDocumentTest extends TestCase
{
    use BuildsInvoiceInput;
    use BuildsParties;
    use BuildsReceivedDocuments;
    use RunsUseCases;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('documents');
        Storage::fake('public');
    }

    #[Test]
    public function an_other_expense_becomes_a_received_invoice_with_its_vat_summary_and_lines(): void
    {
        $owner = $this->frontendUser();
        $business = $this->businessOf($owner);
        $created = $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $business,
                $this->otherExpense($owner),
            ),
        );

        $this->update(
            $owner,
            $created,
            $this->receivedDocumentData(
                $business,
                $this->receivedInvoice($owner),
            ),
        );

        $this->assertDatabaseHas(
            'received_documents',
            [
                'id' => $created->id->value,
                'type' => 'received_invoice',
                'number' => 'FV-2026-001',
                'expense_date' => null,
                'total' => '1210.00',
            ],
        );
        $this->assertDatabaseCount('received_vat_lines', 1);
        $this->assertDatabaseHas(
            'received_document_lines',
            [
                'document_id' => $created->id->value,
                'rate' => '21.00',
                'amount' => '1000.00',
            ],
        );
        $this->assertDatabaseMissing(
            'received_document_lines',
            [
                'document_id' => $created->id->value,
                'amount' => '123.45',
            ],
        );
    }

    #[Test]
    public function another_owners_document_is_not_found_and_stays_unchanged(): void
    {
        $owner = $this->frontendUser();
        $created = $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $this->businessOf($owner),
                $this->otherExpense($owner),
            ),
        );
        $intruder = $this->frontendUser();

        try {
            $this->update(
                $intruder,
                $created,
                $this->receivedDocumentData(
                    $this->businessOf($intruder),
                    $this->otherExpense($intruder, '50.00'),
                ),
            );
            $this->fail('Another owner updated the received document');
        } catch (ReceivedDocumentNotFoundException) {
        }

        $this->assertDatabaseHas(
            'received_documents',
            [
                'id' => $created->id->value,
                'total' => '123.45',
            ],
        );
    }

    #[Test]
    public function a_removed_attachment_is_deleted_after_the_save_and_the_others_are_kept(): void
    {
        $owner = $this->frontendUser();
        $business = $this->businessOf($owner);
        $created = $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $business,
                $this->otherExpense($owner),
                uploads: [
                    $this->pdf('first.pdf'),
                    $this->pdf('second.pdf'),
                ],
            ),
        );
        [$removed, $kept] = $created->attachments;

        $this->update(
            $owner,
            $created,
            $this->withAttachments(
                $this->receivedDocumentData(
                    $business,
                    $this->otherExpenseIn($created),
                ),
                [$this->pdf('third.pdf')],
                [$removed],
            ),
        );

        $stored = ReceivedDocument::findOrFail($created->id->value);
        $this->assertCount(2, $stored->attachments);
        $this->assertSame($kept, $stored->attachments[0]);
        $disk = Storage::disk('documents');
        $disk->assertMissing($removed);
        $disk->assertExists($stored->attachments);
    }

    #[Test]
    public function a_failed_update_keeps_the_stored_files_and_removes_its_new_upload(): void
    {
        $owner = $this->frontendUser();
        $business = $this->businessOf($owner);
        $created = $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $business,
                $this->otherExpense($owner),
                uploads: [$this->pdf('first.pdf')],
            ),
        );
        $archived = $this->categoryOf($owner);
        $categoryQuery = ReceivedDocumentCategory::whereKey($archived->value);
        $categoryQuery->update(['archived_at' => new DateTimeImmutable]);
        $amount = Money::fromString('123.45', Currency::CZK);

        try {
            $this->update(
                $owner,
                $created,
                $this->withAttachments(
                    $this->receivedDocumentData(
                        $business,
                        new OtherExpense(
                            new DateTimeImmutable('2026-01-15'),
                            $amount,
                            [$this->receivedDocumentLine(
                                $archived,
                                null,
                                $amount,
                            )],
                        ),
                    ),
                    [$this->pdf('new.pdf')],
                    $created->attachments,
                ),
            );
            $this->fail('A new line took an archived category');
        } catch (ReceivedDocumentCategoryArchivedException) {
        }

        $disk = Storage::disk('documents');
        $this->assertSame($created->attachments, $disk->allFiles());
    }

    #[Test]
    public function a_line_keeps_its_category_archived_since(): void
    {
        $owner = $this->frontendUser();
        $business = $this->businessOf($owner);
        $created = $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $business,
                $this->otherExpense($owner),
            ),
        );
        [$line] = $created->lines();
        $categoryQuery = ReceivedDocumentCategory::whereKey($line->categoryId->value);
        $categoryQuery->update(['archived_at' => new DateTimeImmutable]);

        $updated = $this->update(
            $owner,
            $created,
            $this->receivedDocumentData(
                $business,
                $this->otherExpenseIn($created),
            ),
        );

        [$updatedLine] = $updated->lines();
        $this->assertTrue(
            $updatedLine->categoryId->equals($line->categoryId),
        );
    }

    #[Test]
    public function a_new_line_does_not_take_a_category_archived_since(): void
    {
        $owner = $this->frontendUser();
        $business = $this->businessOf($owner);
        $created = $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $business,
                $this->otherExpense($owner, '200.00'),
            ),
        );
        [$line] = $created->lines();
        $categoryQuery = ReceivedDocumentCategory::whereKey($line->categoryId->value);
        $categoryQuery->update(['archived_at' => new DateTimeImmutable]);
        $half = Money::fromString('100.00', Currency::CZK);

        $this->expectException(ReceivedDocumentCategoryArchivedException::class);
        $this->update(
            $owner,
            $created,
            $this->receivedDocumentData(
                $business,
                new OtherExpense(
                    new DateTimeImmutable('2026-01-15'),
                    Money::fromString('200.00', Currency::CZK),
                    [
                        $this->receivedDocumentLine(
                            $line->categoryId,
                            null,
                            $half,
                        ),
                        $this->receivedDocumentLine(
                            $line->categoryId,
                            null,
                            $half,
                        ),
                    ],
                ),
            ),
        );
    }

    #[Test]
    public function an_update_interleaved_with_another_keeps_the_files_of_both(): void
    {
        $owner = $this->frontendUser();
        $business = $this->businessOf($owner);
        $created = $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $business,
                $this->otherExpense($owner),
                uploads: [
                    $this->pdf('first.pdf'),
                    $this->pdf('second.pdf'),
                ],
            ),
        );
        [$first, $second] = $created->attachments;
        // The other update commits while this one stores its upload, before it reads the row
        $this->app->instance(
            ReceivedDocumentAttachmentStorageInterface::class,
            $this->storageRunningOnce(
                function () use ($owner, $business, $created, $first): void {
                    $this->update(
                        $owner,
                        $created,
                        $this->withAttachments(
                            $this->receivedDocumentData(
                                $business,
                                $this->otherExpenseIn($created),
                            ),
                            [$this->pdf('other.pdf')],
                            [$first],
                        ),
                    );
                },
            ),
        );

        $this->update(
            $owner,
            $created,
            $this->withAttachments(
                $this->receivedDocumentData(
                    $business,
                    $this->otherExpenseIn($created),
                ),
                [$this->pdf('this.pdf')],
                [$second],
            ),
        );

        $stored = ReceivedDocument::findOrFail($created->id->value);
        $this->assertCount(2, $stored->attachments);
        $disk = Storage::disk('documents');
        $this->assertEqualsCanonicalizing($stored->attachments, $disk->allFiles());
    }

    #[Test]
    public function the_logo_copy_stays_with_the_same_contact_and_goes_with_it(): void
    {
        $owner = $this->frontendUser();
        $business = $this->businessOf($owner);
        $disk = Storage::disk('public');
        $disk->put('sources/contact.png', 'contact logo');
        $contact = $this->contactOf($owner);
        $contact->update(['logo' => 'sources/contact.png']);
        $contactId = ContactId::fromInt($contact->id);
        $created = $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $business,
                $this->otherExpense($owner),
                $contactId,
            ),
        );
        $copy = $created->parties->supplierLogo;
        $this->assertNotNull($copy);

        // The form sends the stored snapshot of the same contact back
        $data = $this->receivedDocumentData(
            $business,
            $this->otherExpenseIn($created),
            $contactId,
        );
        $kept = $this->update(
            $owner,
            $created,
            new ReceivedDocumentWriteData(
                $data->businessId,
                $data->contactId,
                null,
                $created->parties->supplier,
                null,
                $data->document,
                null,
                null,
            ),
        );
        $this->assertSame($copy, $kept->parties->supplierLogo);

        $oneOff = $this->update(
            $owner,
            $kept,
            $this->receivedDocumentData(
                $business,
                $this->otherExpenseIn($created),
            ),
        );
        $this->assertNull($oneOff->parties->supplierLogo);
        $disk->assertMissing($copy);
        $disk->assertExists('sources/contact.png');
    }

    private function update(
        User $owner,
        ReceivedDocumentDTO $document,
        ReceivedDocumentWriteData $data,
    ): ReceivedDocumentDTO {
        return $this->runAs(
            $this->idOf($owner),
            new UpdateReceivedDocument(
                $this->idOf($owner),
                $document->id,
                $data,
            ),
        );
    }

    /** The other expense of the stored document, with its line and category unchanged. */
    private function otherExpenseIn(ReceivedDocumentDTO $document): OtherExpense
    {
        $stored = $document->document;
        $this->assertInstanceOf(OtherExpense::class, $stored);

        return $stored;
    }

    /**
     * @param  list<IncomingFile>  $uploads
     * @param  list<string>  $removed
     */
    private function withAttachments(
        ReceivedDocumentWriteData $data,
        array $uploads,
        array $removed,
    ): ReceivedDocumentWriteData {
        return new ReceivedDocumentWriteData(
            $data->businessId,
            $data->contactId,
            $data->bankAccountId,
            $data->supplier,
            $data->account,
            $data->document,
            $data->reference,
            $data->note,
            $uploads,
            $removed,
        );
    }

    private function pdf(string $name): IncomingFile
    {
        return $this->incomingFile(
            $name,
            'application/pdf',
            '%PDF-1.4 ' . $name,
        );
    }

    private function contactOf(User $owner): Contact
    {
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(['user_id' => $owner->id]);
        $addressFactory = Address::factory();
        $addressFactory->create(['business_id' => null, 'contact_id' => $contact->id]);

        return $contact;
    }

    /** The real storage, which runs the callback once, before it stores its first file. */
    private function storageRunningOnce(Closure $before): ReceivedDocumentAttachmentStorageInterface
    {
        return new class(
            $this->app->make(PrivateReceivedDocumentAttachmentStorage::class),
            $before,
        ) implements ReceivedDocumentAttachmentStorageInterface
        {
            public function __construct(
                private readonly ReceivedDocumentAttachmentStorageInterface $storage,
                private ?Closure $before,
            ) {}

            public function store(UserId $owner, IncomingFile $file): string
            {
                $before = $this->before;
                $this->before = null;
                if ($before !== null) {
                    $before();
                }

                return $this->storage->store($owner, $file);
            }

            public function read(string $path): ?string
            {
                return $this->storage->read($path);
            }

            public function delete(string $path): void
            {
                $this->storage->delete($path);
            }
        };
    }
}
