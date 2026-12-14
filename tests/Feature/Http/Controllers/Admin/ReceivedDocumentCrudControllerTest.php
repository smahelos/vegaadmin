<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Admin;

use App\Domain\Party\DTO\DocumentParties;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentWriteRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Infrastructure\Persistence\Eloquent\ReceivedDocument\Repositories\EloquentReceivedDocumentRepository;
use App\Models\Address;
use App\Models\BankAccount;
use App\Models\Contact;
use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentCategory;
use App\Models\RoleLimit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\Support\BuildsInvoiceInput;
use Tests\Support\BuildsReceivedDocumentInput;
use Tests\TestCase;
use Tests\Traits\CreatesAdminTestEnvironment;

final class ReceivedDocumentCrudControllerTest extends TestCase
{
    use BuildsInvoiceInput;
    use BuildsReceivedDocumentInput;
    use CreatesAdminTestEnvironment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAdminTestEnvironment();
        $this->actingAs($this->adminUser, 'backpack');
    }

    /** @return array<string, array{array<string, mixed>}> */
    public static function emptyAttachments(): array
    {
        return [
            'no field' => [[]],
            'empty list' => [['attachments' => []]],
            'no selection in a browser' => [['attachments' => ['']]],
            'null field' => [['attachments' => null]],
        ];
    }

    #[Test]
    #[DataProvider('emptyAttachments')]
    public function creates_and_updates_a_received_document_without_an_attachment(array $attachments): void
    {
        [$business] = $this->issuerOf($this->adminUser);
        $data = $this->receivedDocumentInput($business, $attachments);
        $httpResponse = $this->post('/admin/received-document', $data);
        $httpResponse = $httpResponse->assertSessionHasNoErrors();
        $httpResponse->assertRedirect();
        $receivedDocumentQuery = ReceivedDocument::where('reference_number', $data['reference_number']);
        $receivedDocument = $receivedDocumentQuery->sole();
        $this->assertSame([], $receivedDocument->attachments);
        $httpResponse = $this->put('/admin/received-document/' . $receivedDocument->id, $data);
        $httpResponse = $httpResponse->assertSessionHasNoErrors();
        $httpResponse->assertRedirect();
        $this->assertSame([], $receivedDocument->fresh()->attachments);
    }

    #[Test]
    public function create_and_edit_forms_send_attachments_as_multipart_data(): void
    {
        $httpResponse = $this->get('/admin/received-document/create');
        $httpResponse = $httpResponse->assertOk();
        $httpResponse->assertSee('enctype="multipart/form-data"', false);
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create();
        $httpResponse = $this->get(
            '/admin/received-document/' . $receivedDocument->id . '/edit',
        );
        $httpResponse = $httpResponse->assertOk();
        $httpResponse->assertSee('enctype="multipart/form-data"', false);
        $this->assertMatchesRegularExpression(
            '/<select(?=[^>]*name="user_id")(?=[^>]*disabled)[^>]*>/',
            $httpResponse->getContent(),
        );
    }

    #[Test]
    public function the_category_choice_offers_the_owners_active_categories_matching_the_term_and_the_kept_one(): void
    {
        $categoryFactory = ReceivedDocumentCategory::factory();
        $service = $categoryFactory->create(
            [
                'user_id' => $this->regularUser->id,
                'name' => 'Služby',
            ],
        );
        $categoryFactory->create(
            [
                'user_id' => $this->regularUser->id,
                'name' => 'Materiál',
            ],
        );
        $archived = $categoryFactory->create(
            [
                'user_id' => $this->regularUser->id,
                'name' => 'Školení',
                'archived_at' => CarbonImmutable::now(),
            ],
        );
        $categoryFactory->create(['name' => 'Služby cizí']);

        $searchResponse = $this->getJson(
            route(
                'admin.received-documents.categories',
                [
                    'user_id' => $this->regularUser->id,
                    'q' => 'služ',
                ],
            ),
        );
        $keptResponse = $this->getJson(
            route(
                'admin.received-documents.categories',
                [
                    'user_id' => $this->regularUser->id,
                    'kept' => $archived->id,
                ],
            ),
        );

        $searchResponse->assertOk();
        $searchResponse->assertExactJson(
            [
                'data' => [
                    ['id' => $service->id, 'name' => 'Služby'],
                ],
            ],
        );
        $keptNames = $keptResponse->json('data.*.name');
        $this->assertSame([
            'Materiál',
            'Školení',
            'Služby',
        ], $keptNames);
    }

    #[Test]
    public function create_form_names_the_currencies(): void
    {
        $httpResponse = $this->get('/admin/received-document/create');

        $httpResponse = $httpResponse->assertOk();
        $this->assertMatchesRegularExpression(
            '/<option value="CZK"[^>]*>CZK – \\p{L}/u',
            (string) $httpResponse->getContent(),
        );
    }

    #[Test]
    public function creates_a_received_document_with_the_business_as_customer_and_a_one_off_supplier(): void
    {
        [$business] = $this->issuerOf($this->adminUser);
        $data = $this->receivedDocumentInput(
            $business,
            [
                'account_number' => '2001234561',
                'account_bank_code' => '2010',
                'account_country' => 'CZ',
            ],
        );
        $httpResponse = $this->post('/admin/received-document', $data);
        $httpResponse = $httpResponse->assertSessionHasNoErrors();
        $httpResponse->assertRedirect();
        $this->assertDatabaseHas(
            'received_documents',
            [
                'reference_number' => $data['reference_number'],
                'business_id' => $business->id,
                'customer_name' => $business->name,
                'supplier_name' => 'One-off supplier',
                'amount' => '123.45',
                'account_number' => '2001234561',
            ],
        );
    }

    #[Test]
    public function a_received_documents_own_business_needs_no_address_and_keeps_its_optional_customer_fields(): void
    {
        [$business] = $this->issuerOf($this->adminUser);
        $addressQuery = Address::where('business_id', $business->id);
        $addressQuery->delete();
        $data = $this->receivedDocumentInput($business);
        $httpResponse = $this->post('/admin/received-document', $data);
        $httpResponse = $httpResponse->assertSessionHasNoErrors();
        $httpResponse->assertRedirect();
        $this->assertDatabaseHas(
            'received_documents',
            [
                'reference_number' => $data['reference_number'],
                'business_id' => $business->id,
                'customer_name' => $business->name,
                'customer_street' => null,
                'customer_city' => null,
                'supplier_name' => 'One-off supplier',
            ],
        );
    }

    #[Test]
    public function a_new_contact_and_its_account_are_copied_and_typed_values_are_ignored(): void
    {
        [$business] = $this->issuerOf($this->adminUser);
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(['user_id' => $this->adminUser->id]);
        $addressFactory = Address::factory();
        $address = $addressFactory->create(['business_id' => null, 'contact_id' => $contact->id]);
        $bankAccountFactory = BankAccount::factory();
        $bankAccountFactory = $bankAccountFactory->ownedBy($contact);
        $account = $bankAccountFactory->create();
        $data = $this->receivedDocumentInput(
            $business,
            [
                'contact_id' => $contact->id,
                'bank_account_id' => $account->id,
                'supplier_country' => 'invalid',
                'account_iban' => 'invalid',
            ],
        );
        $httpResponse = $this->post('/admin/received-document', $data);
        $httpResponse = $httpResponse->assertSessionHasNoErrors();
        $httpResponse->assertRedirect();
        $this->assertDatabaseHas(
            'received_documents',
            [
                'reference_number' => $data['reference_number'],
                'supplier_name' => $contact->name,
                'supplier_street' => $address->street,
                'account_number' => $account->number,
            ],
        );
    }

    #[Test]
    public function keeping_the_contact_and_account_preserves_the_account_snapshot_and_saves_document_corrections(): void
    {
        [$business] = $this->issuerOf($this->adminUser);
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(['user_id' => $this->adminUser->id, 'archived_at' => now()]);
        $bankAccountFactory = BankAccount::factory();
        $bankAccountFactory = $bankAccountFactory->ownedBy($contact);
        $account = $bankAccountFactory->create(['archived_at' => now()]);
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(
            [
                'user_id' => $this->adminUser->id,
                'business_id' => $business->id,
                'contact_id' => $contact->id,
                'bank_account_id' => $account->id,
                'account_number' => '2001234561',
                'account_bank_code' => '2010',
                'account_country' => 'CZ',
            ],
        );
        $httpResponse = $this->put(
            '/admin/received-document/' . $receivedDocument->id,
            $this->receivedDocumentInput(
                $business,
                [
                    'contact_id' => $contact->id,
                    'bank_account_id' => $account->id,
                    'supplier_name' => 'Document correction',
                ],
            ),
        );
        $httpResponse = $httpResponse->assertSessionHasNoErrors();
        $httpResponse->assertRedirect();
        $this->assertSame('Document correction', $receivedDocument->fresh()->supplier_name);
        $this->assertSame('2001234561', $receivedDocument->fresh()->account_number);
        $this->assertSame($contact->name, $contact->fresh()->name);
    }

    #[Test]
    public function a_changed_contact_replaces_the_supplier(): void
    {
        [$business] = $this->issuerOf($this->adminUser);
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(
            ['user_id' => $this->adminUser->id, 'business_id' => $business->id],
        );
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(['user_id' => $this->adminUser->id]);
        $addressFactory = Address::factory();
        $addressFactory->create(['business_id' => null, 'contact_id' => $contact->id]);
        $httpResponse = $this->put(
            '/admin/received-document/' . $receivedDocument->id,
            $this->receivedDocumentInput($business, ['contact_id' => $contact->id]),
        );
        $httpResponse->assertSessionHasNoErrors();
        $this->assertSame($contact->name, $receivedDocument->fresh()->supplier_name);
    }

    #[Test]
    public function an_account_of_a_different_contact_is_rejected(): void
    {
        [$business] = $this->issuerOf($this->adminUser);
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(['user_id' => $this->adminUser->id]);
        $bankAccountFactory = BankAccount::factory();
        $bankAccountFactory = $bankAccountFactory->ownedBy(
            $contactFactory->create(['user_id' => $this->adminUser->id]),
        );
        $account = $bankAccountFactory->create();
        $httpResponse = $this->post(
            '/admin/received-document',
            $this->receivedDocumentInput(
                $business,
                ['contact_id' => $contact->id, 'bank_account_id' => $account->id],
            ),
        );
        $httpResponse->assertSessionHasErrors('bank_account_id');
    }

    #[Test]
    public function another_owners_business_is_rejected(): void
    {
        [$business] = $this->issuerOf($this->regularUser);
        $httpResponse = $this->post(
            '/admin/received-document',
            $this->receivedDocumentInput($business, ['user_id' => $this->adminUser->id]),
        );
        $httpResponse->assertSessionHasErrors('business_id');
    }

    #[Test]
    public function newly_selected_archived_contacts_are_rejected(): void
    {
        [$business] = $this->issuerOf($this->adminUser);
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(['user_id' => $this->adminUser->id, 'archived_at' => now()]);
        $httpResponse = $this->post(
            '/admin/received-document',
            $this->receivedDocumentInput($business, ['contact_id' => $contact->id]),
        );
        $httpResponse->assertSessionHasErrors('contact_id');
    }

    #[Test]
    public function editing_keeps_the_stored_owner_whatever_owner_is_submitted(): void
    {
        [$business] = $this->issuerOf($this->regularUser);
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(['user_id' => $this->regularUser->id]);
        $httpResponse = $this->put(
            '/admin/received-document/' . $receivedDocument->id,
            $this->receivedDocumentInput(
                $business,
                [
                    'user_id' => $this->adminUser->id,
                    'description' => 'Corrected description',
                ],
            ),
        );
        $httpResponse = $httpResponse->assertSessionHasNoErrors();
        $httpResponse->assertRedirect();
        $stored = $receivedDocument->fresh();
        $this->assertSame($this->regularUser->id, $stored->user_id);
        $this->assertSame('Corrected description', $stored->description);
    }

    #[Test]
    public function an_owner_without_a_plan_role_gets_no_received_document_whatever_the_admin_may_do(): void
    {
        $userFactory = User::factory();
        $owner = $userFactory->create();
        [$business] = $this->issuerOf($owner);
        $data = $this->receivedDocumentInput($business);
        $httpResponse = $this->post('/admin/received-document', $data);
        $httpResponse->assertForbidden();
        $this->assertDatabaseMissing('received_documents', ['reference_number' => $data['reference_number']]);
    }

    #[Test]
    public function an_update_for_an_owner_without_a_plan_role_is_refused(): void
    {
        $userFactory = User::factory();
        $owner = $userFactory->create();
        [$business] = $this->issuerOf($owner);
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(
            ['user_id' => $owner->id, 'description' => 'Kept'],
        );
        $httpResponse = $this->put(
            '/admin/received-document/' . $receivedDocument->id,
            $this->receivedDocumentInput(
                $business,
                ['description' => 'Changed'],
            ),
        );
        $httpResponse->assertForbidden();
        $this->assertSame('Kept', $receivedDocument->fresh()->description);
    }

    #[Test]
    public function a_received_document_an_admin_creates_counts_against_the_owners_quota(): void
    {
        $role = Role::findByName('frontend_user', 'web');
        $roleLimitQuery = RoleLimit::where('role_id', $role->id);
        $roleLimitQuery->update(['received_documents' => 1]);
        [$business] = $this->issuerOf($this->regularUser);
        $data = $this->receivedDocumentInput($business);
        $httpResponse = $this->post('/admin/received-document', $data);
        $httpResponse = $httpResponse->assertSessionHasNoErrors();
        $httpResponse->assertRedirect();
        $this->assertDatabaseHas('received_documents', ['reference_number' => $data['reference_number']]);
        $httpResponse = $this->post(
            '/admin/received-document',
            array_replace($data, ['reference_number' => 'blocked']),
        );
        $httpResponse->assertRedirect();
        $this->assertDatabaseMissing('received_documents', ['reference_number' => 'blocked']);
    }

    #[Test]
    public function a_failed_received_document_removes_only_its_new_files(): void
    {
        Storage::fake('documents');
        [$business] = $this->issuerOf($this->adminUser);
        $data = $this->receivedDocumentInput($business);
        $fileFactory = UploadedFile::fake();
        $httpResponse = $this->post(
            '/admin/received-document',
            $data + [
                'attachments' => [$fileFactory->createWithContent('receipt.pdf', '%PDF-1.4 receipt')],
            ],
        );
        $httpResponse->assertSessionHasNoErrors();
        $receivedDocumentQuery = ReceivedDocument::where('reference_number', $data['reference_number']);
        $receivedDocument = $receivedDocumentQuery->sole();
        $path = $receivedDocument->attachments[0];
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
        $this->withoutExceptionHandling();
        try {
            $this->post(
                '/admin/received-document',
                array_replace(
                    $data,
                    [
                        'reference_number' => 'FAILED',
                        'attachments' => [
                            $fileFactory->createWithContent('receipt.pdf', '%PDF-1.4 receipt'),
                            $fileFactory->createWithContent('new.pdf', '%PDF-1.4 new receipt'),
                        ],
                    ],
                ),
            );
            $this->fail('The received document write did not fail');
        } catch (RuntimeException $exception) {
            $this->assertSame('Persistence failed', $exception->getMessage());
        }
        $disk = Storage::disk('documents');
        $this->assertSame(
            [$path],
            $disk->allFiles(),
        );
        $this->assertSame([$path], $receivedDocument->fresh()->attachments);
        $this->assertDatabaseMissing('received_documents', ['reference_number' => 'FAILED']);
    }

    #[Test]
    public function attachments_are_stored_privately_in_the_owners_directory(): void
    {
        Storage::fake('documents');
        Storage::fake('public');
        [$business] = $this->issuerOf($this->adminUser);
        $fileFactory = UploadedFile::fake();
        $data = $this->receivedDocumentInput(
            $business,
            [
                'attachments' => [
                    $fileFactory->createWithContent('receipt.pdf', '%PDF-1.4 receipt'),
                    $fileFactory->image('photo.jpg'),
                    $fileFactory->image('scan.png'),
                ],
            ],
        );

        $httpResponse = $this->post('/admin/received-document', $data);

        $httpResponse->assertSessionHasNoErrors();
        $receivedDocumentQuery = ReceivedDocument::where('reference_number', $data['reference_number']);
        $receivedDocument = $receivedDocumentQuery->sole();
        $directory = preg_quote($this->adminUser->id . '/received-documents/', '~');
        $extensions = [];
        foreach ($receivedDocument->attachments as $path) {
            $this->assertMatchesRegularExpression('~^' . $directory . '[0-9a-f-]{36}\.(pdf|jpg|png)$~', $path);
            $extensions[] = pathinfo($path, PATHINFO_EXTENSION);
        }
        $this->assertSame([
            'pdf',
            'jpg',
            'png',
        ], $extensions);
        $disk = Storage::disk('documents');
        $this->assertCount(3, $disk->allFiles());
        $disk = Storage::disk('public');
        $this->assertSame([], $disk->allFiles());
    }

    #[Test]
    public function uploads_preserves_and_removes_only_the_received_documents_own_attachments(): void
    {
        Storage::fake('documents');
        [$business] = $this->issuerOf($this->adminUser);
        $data = $this->receivedDocumentInput($business);
        $fileFactory = UploadedFile::fake();
        $httpResponse = $this->post(
            '/admin/received-document',
            $data + ['attachments' => [$fileFactory->create(
                'receipt.pdf',
                12,
                'application/pdf',
            )]],
        );
        $httpResponse->assertSessionHasNoErrors();
        $receivedDocumentQuery = ReceivedDocument::where('reference_number', $data['reference_number']);
        $receivedDocument = $receivedDocumentQuery->sole();
        $path = $receivedDocument->attachments[0];
        $disk = Storage::disk('documents');
        $disk->assertExists($path);
        $httpResponse = $this->get(
            '/admin/received-document/' . $receivedDocument->id . '/edit',
        );
        $httpResponse = $httpResponse->assertOk();
        $httpResponse = $httpResponse->assertSee(
            route(
                'admin.received-documents.attachments.download',
                [$receivedDocument->id, basename($path)],
            ),
        );
        $httpResponse->assertSee('la-file-pdf');
        $httpResponse = $this->put('/admin/received-document/' . $receivedDocument->id, $data);
        $httpResponse->assertSessionHasNoErrors();
        $this->assertSame([$path], $receivedDocument->fresh()->attachments);
        $foreign = '1/received-documents/00000000-0000-0000-0000-000000000000.pdf';
        $disk->put($foreign, 'private');
        $httpResponse = $this->put(
            '/admin/received-document/' . $receivedDocument->id,
            $data + ['attachments_removed' => json_encode([$path, $foreign])],
        );
        $httpResponse->assertSessionHasNoErrors();
        $this->assertSame([], $receivedDocument->fresh()->attachments);
        $disk->assertMissing($path);
        $disk->assertExists($foreign);
    }

    #[Test]
    public function deleting_removes_the_row_its_attachments_and_the_supplier_logo_copy(): void
    {
        $receivedDocument = $this->receivedDocumentWithFiles();
        $attachment = $receivedDocument->attachments[0];
        $logo = $receivedDocument->supplier_logo;

        $httpResponse = $this->delete('/admin/received-document/' . $receivedDocument->id);

        $httpResponse->assertOk();
        $this->assertModelMissing($receivedDocument);
        $disk = Storage::disk('documents');
        $disk->assertMissing($attachment);
        $disk = Storage::disk('public');
        $disk->assertMissing($logo);
    }

    #[Test]
    public function deleting_keeps_the_same_file_of_another_received_document(): void
    {
        $receivedDocument = $this->receivedDocumentWithFiles();
        [$business] = $this->issuerOf($this->adminUser);
        $fileFactory = UploadedFile::fake();
        $data = $this->receivedDocumentInput(
            $business,
            ['attachments' => [$fileFactory->createWithContent('copy.pdf', '%PDF-1.4 receipt')]],
        );
        $httpResponse = $this->post('/admin/received-document', $data);
        $httpResponse->assertSessionHasNoErrors();
        $receivedDocumentQuery = ReceivedDocument::where('reference_number', $data['reference_number']);
        $copy = $receivedDocumentQuery->sole();
        $this->assertNotSame($receivedDocument->attachments, $copy->attachments);

        $httpResponse = $this->delete('/admin/received-document/' . $receivedDocument->id);

        $httpResponse->assertOk();
        $disk = Storage::disk('documents');
        $disk->assertExists($copy->attachments[0]);
    }

    #[Test]
    public function an_update_locks_the_row_so_a_concurrent_delete_cannot_orphan_its_new_files(): void
    {
        [$business] = $this->issuerOf($this->adminUser);
        $data = $this->receivedDocumentInput($business);
        $httpResponse = $this->post('/admin/received-document', $data);
        $httpResponse->assertSessionHasNoErrors();
        $receivedDocumentQuery = ReceivedDocument::where('reference_number', $data['reference_number']);
        $receivedDocument = $receivedDocumentQuery->sole();
        DB::enableQueryLog();

        $httpResponse = $this->put('/admin/received-document/' . $receivedDocument->id, $data);

        $httpResponse->assertSessionHasNoErrors();
        $statements = array_column(DB::getQueryLog(), 'query');
        $this->assertNotEmpty(
            preg_grep('/^select .* from `received_documents` .* for update$/', $statements),
        );
    }

    #[Test]
    public function a_failed_delete_keeps_the_row_and_its_files(): void
    {
        $receivedDocument = $this->receivedDocumentWithFiles();
        $this->app->instance(
            ReceivedDocumentWriteRepositoryInterface::class,
            new class(new EloquentReceivedDocumentRepository) implements ReceivedDocumentWriteRepositoryInterface
            {
                public function __construct(
                    private readonly ReceivedDocumentWriteRepositoryInterface $repository,
                ) {}

                public function findByIdForUpdate(ReceivedDocumentId $id, WriteScope $scope): ?ReceivedDocumentDTO
                {
                    return $this->repository->findByIdForUpdate($id, $scope);
                }

                public function create(
                    WriteScope $scope,
                    ReceivedDocumentWriteData $data,
                    DocumentParties $parties,
                    array $attachments,
                ): ReceivedDocumentDTO {
                    return $this->repository->create(
                        $scope,
                        $data,
                        $parties,
                        $attachments,
                    );
                }

                public function update(
                    ReceivedDocumentId $id,
                    WriteScope $scope,
                    ReceivedDocumentWriteData $data,
                    DocumentParties $parties,
                    array $attachments,
                ): ReceivedDocumentDTO {
                    return $this->repository->update(
                        $id,
                        $scope,
                        $data,
                        $parties,
                        $attachments,
                    );
                }

                public function delete(ReceivedDocumentId $id, WriteScope $scope): void
                {
                    throw new RuntimeException('Persistence failed');
                }
            },
        );
        $this->withoutExceptionHandling();
        try {
            $this->delete('/admin/received-document/' . $receivedDocument->id);
            $this->fail('The received document delete did not fail');
        } catch (RuntimeException $exception) {
            $this->assertSame('Persistence failed', $exception->getMessage());
        }

        $this->assertModelExists($receivedDocument);
        $disk = Storage::disk('documents');
        $disk->assertExists($receivedDocument->attachments[0]);
        $disk = Storage::disk('public');
        $disk->assertExists($receivedDocument->supplier_logo);
    }

    #[Test]
    public function show_and_list_render_the_saved_supplier(): void
    {
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(['supplier_name' => 'Saved supplier']);
        $httpResponse = $this->get(
            '/admin/received-document/' . $receivedDocument->id . '/show',
        );
        $httpResponse = $httpResponse->assertOk();
        $httpResponse->assertSee('Saved supplier');
        $httpResponse = $this->get('/admin/received-document');
        $httpResponse->assertOk();
    }

    #[Test]
    public function the_detail_links_each_attachment_to_its_download(): void
    {
        $receivedDocument = $this->receivedDocumentWithFiles();
        $name = basename($receivedDocument->attachments[0]);
        $url = route('admin.received-documents.attachments.download', [$receivedDocument->id, $name]);

        $httpResponse = $this->get(
            '/admin/received-document/' . $receivedDocument->id . '/show',
        );

        $httpResponse = $httpResponse->assertOk();
        $httpResponse->assertSee('<a href="' . $url . '">' . $name . '</a>', false);
    }

    #[Test]
    public function an_admin_downloads_an_attachment_of_any_owner(): void
    {
        Storage::fake('documents');
        $path = $this->regularUser->id . '/received-documents/1b4e28ba-2fa1-11d2-883f-0016d3cca427.pdf';
        $disk = Storage::disk('documents');
        $disk->put($path, '%PDF-1.4 receipt');
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(
            ['user_id' => $this->regularUser->id, 'attachments' => [$path]],
        );
        $name = basename($path);

        $httpResponse = $this->get(
            route('admin.received-documents.attachments.download', [$receivedDocument->id, $name]),
        );

        $httpResponse = $httpResponse->assertOk();
        $this->assertSame('%PDF-1.4 receipt', $httpResponse->getContent());
        $httpResponse = $httpResponse->assertHeader('Content-Type', 'application/pdf');
        $httpResponse = $httpResponse->assertHeader('Content-Disposition', 'attachment; filename=' . $name);
        $httpResponse->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    #[Test]
    public function an_attachment_the_received_document_does_not_list_is_not_found(): void
    {
        $receivedDocument = $this->receivedDocumentWithFiles();
        $foreign = '1/received-documents/00000000-0000-0000-0000-000000000000.pdf';
        $disk = Storage::disk('documents');
        $disk->put($foreign, 'private');

        $httpResponse = $this->get(
            route(
                'admin.received-documents.attachments.download',
                [$receivedDocument->id, basename($foreign)],
            ),
        );

        $httpResponse->assertNotFound();
    }

    #[Test]
    public function guests_and_admins_without_permission_cannot_download_attachments(): void
    {
        $receivedDocument = $this->receivedDocumentWithFiles();
        $url = route(
            'admin.received-documents.attachments.download',
            [$receivedDocument->id, basename($receivedDocument->attachments[0])],
        );
        $auth = auth('backpack');
        $auth->logout();
        $httpResponse = $this->get($url);
        $httpResponse->assertRedirect(
            route('backpack.auth.login'),
        );
        $httpClient = $this->actingAs($this->regularUser, 'backpack');
        $httpResponse = $httpClient->get($url);
        $httpResponse->assertForbidden();
    }

    #[Test]
    public function guests_and_users_without_permission_cannot_write_received_documents(): void
    {
        $auth = auth('backpack');
        $auth->logout();
        $httpResponse = $this->post('/admin/received-document', []);
        $httpResponse->assertRedirect(
            route('backpack.auth.login'),
        );
        $httpClient = $this->actingAs($this->regularUser, 'backpack');
        $httpResponse = $httpClient->post('/admin/received-document', []);
        $httpResponse->assertForbidden();
        $httpResponse = $this->get('/admin/received-document/create');
        $httpResponse->assertForbidden();
        $httpResponse = $this->getJson(
            route('admin.received-documents.categories', ['user_id' => $this->regularUser->id]),
        );
        $httpResponse->assertForbidden();
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create();
        $httpResponse = $this->delete('/admin/received-document/' . $receivedDocument->id);
        $httpResponse->assertForbidden();
        $this->assertModelExists($receivedDocument);
    }

    private function receivedDocumentWithFiles(): ReceivedDocument
    {
        Storage::fake('documents');
        Storage::fake('public');
        [$business] = $this->issuerOf($this->adminUser);
        $fileFactory = UploadedFile::fake();
        $data = $this->receivedDocumentInput(
            $business,
            [
                'attachments' => [$fileFactory->createWithContent('receipt.pdf', '%PDF-1.4 receipt')],
                'supplier_logo' => $fileFactory->image('supplier.png'),
            ],
        );
        $httpResponse = $this->post('/admin/received-document', $data);
        $httpResponse->assertSessionHasNoErrors();
        $receivedDocumentQuery = ReceivedDocument::where('reference_number', $data['reference_number']);
        $receivedDocument = $receivedDocumentQuery->sole();
        $disk = Storage::disk('documents');
        $disk->assertExists($receivedDocument->attachments[0]);
        $disk = Storage::disk('public');
        $this->assertNotNull($receivedDocument->supplier_logo);
        $disk->assertExists($receivedDocument->supplier_logo);

        return $receivedDocument;
    }
}
