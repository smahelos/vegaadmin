<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Admin;

use App\Domain\Party\DTO\DocumentParties;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentWriteRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Models\Address;
use App\Models\Contact;
use App\Models\ReceivedDocument;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Tests\Support\BuildsInvoiceInput;
use Tests\Support\BuildsReceivedDocumentInput;
use Tests\TestCase;
use Tests\Traits\CreatesAdminTestEnvironment;

final class DocumentSupplierLogoTest extends TestCase
{
    use BuildsInvoiceInput;
    use BuildsReceivedDocumentInput;
    use CreatesAdminTestEnvironment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAdminTestEnvironment();
        $this->actingAs($this->adminUser, 'backpack');
        Storage::fake('public');
        Storage::fake('documents');
    }

    #[Test]
    public function a_received_document_uses_the_external_contact_logo_and_keeps_it_when_its_business_changes(): void
    {
        [$business] = $this->issuerOf($this->adminUser);
        $business->update(
            ['logo' => $this->sourceLogo('own-company.png')],
        );
        $contact = $this->supplierContact('external.png');
        $data = $this->receivedDocumentInput($business, ['contact_id' => $contact->id]);
        $httpResponse = $this->post('/admin/received-document', $data);
        $httpResponse->assertSessionHasNoErrors();
        $receivedDocumentQuery = ReceivedDocument::where('reference_number', $data['reference_number']);
        $receivedDocument = $receivedDocumentQuery->sole();
        $copy = $receivedDocument->supplier_logo;
        $this->assertOwnCopy($contact->logo, $copy);
        $httpResponse = $this->get(
            '/admin/received-document/' . $receivedDocument->id . '/show',
        );
        $httpResponse = $httpResponse->assertOk();
        $httpResponse->assertSee($copy);
        $disk = Storage::disk('public');
        $this->assertNotSame(
            $disk->get($business->logo),
            $disk->get($copy),
        );
        $disk->delete($contact->logo);
        $contact->update(['logo' => null]);
        [$secondBusiness] = $this->issuerOf($this->adminUser);
        $data['business_id'] = $secondBusiness->id;
        // Editing the saved form submits its copied supplier identity.
        $data['supplier_company_number'] = $receivedDocument->supplier_company_number;
        $data['supplier_registration_country'] = $receivedDocument->supplier_registration_country;
        $httpResponse = $this->put('/admin/received-document/' . $receivedDocument->id, $data);
        $httpResponse->assertSessionHasNoErrors();
        $freshReceivedDocument = $receivedDocument->fresh();
        $this->assertSame($copy, $freshReceivedDocument->supplier_logo);
        $this->assertSame($contact->company_number, $freshReceivedDocument->supplier_company_number);
        $disk->assertExists($copy);
    }

    #[Test]
    public function changing_a_received_document_contact_copies_the_new_logo_and_removing_the_contact_clears_it(): void
    {
        [$business] = $this->issuerOf($this->adminUser);
        $first = $this->supplierContact('first.png');
        $second = $this->supplierContact('second.png');
        $data = $this->receivedDocumentInput($business, ['contact_id' => $first->id]);
        $httpResponse = $this->post('/admin/received-document', $data);
        $httpResponse->assertSessionHasNoErrors();
        $receivedDocumentQuery = ReceivedDocument::where('reference_number', $data['reference_number']);
        $receivedDocument = $receivedDocumentQuery->sole();
        $old = $receivedDocument->supplier_logo;
        $data['contact_id'] = $second->id;
        $httpResponse = $this->put('/admin/received-document/' . $receivedDocument->id, $data);
        $httpResponse->assertSessionHasNoErrors();
        $copy = $receivedDocument->fresh()->supplier_logo;
        $this->assertOwnCopy($second->logo, $copy);
        $disk = Storage::disk('public');
        $disk->assertMissing($old);
        $data['contact_id'] = null;
        $httpResponse = $this->put('/admin/received-document/' . $receivedDocument->id, $data);
        $httpResponse->assertSessionHasNoErrors();
        $this->assertNull($receivedDocument->fresh()->supplier_logo);
        $disk->assertMissing($copy);
    }

    #[Test]
    public function a_one_off_received_document_logo_belongs_only_to_that_document(): void
    {
        [$business] = $this->issuerOf($this->adminUser);
        $business->update(
            ['logo' => $this->sourceLogo('own.png')],
        );
        $fileFactory = UploadedFile::fake();
        $data = $this->receivedDocumentInput(
            $business,
            ['supplier_logo' => $fileFactory->image('external.png')],
        );
        $httpResponse = $this->post('/admin/received-document', $data);
        $httpResponse->assertSessionHasNoErrors();
        $receivedDocumentQuery = ReceivedDocument::where('reference_number', $data['reference_number']);
        $receivedDocument = $receivedDocumentQuery->sole();
        $copy = $receivedDocument->supplier_logo;
        $this->assertNotNull($copy);
        $this->assertNotSame($business->logo, $copy);
        unset($data['supplier_logo']);
        $httpResponse = $this->put('/admin/received-document/' . $receivedDocument->id, $data);
        $httpResponse->assertSessionHasNoErrors();
        $this->assertSame($copy, $receivedDocument->fresh()->supplier_logo);
        $data['remove_supplier_logo'] = '1';
        $httpResponse = $this->put('/admin/received-document/' . $receivedDocument->id, $data);
        $httpResponse->assertSessionHasNoErrors();
        $this->assertNull($receivedDocument->fresh()->supplier_logo);
        $disk = Storage::disk('public');
        $disk->assertMissing($copy);
        $this->assertSame($business->logo, $business->fresh()->logo);
    }

    #[Test]
    public function an_uploaded_logo_replaces_the_contact_logo_only_for_that_received_document(): void
    {
        [$business] = $this->issuerOf($this->adminUser);
        $contact = $this->supplierContact('external.png');
        $disk = Storage::disk('public');
        $disk->delete($contact->logo);
        $contact->update(['logo' => null]);
        $fileFactory = UploadedFile::fake();
        $data = $this->receivedDocumentInput(
            $business,
            ['contact_id' => $contact->id, 'supplier_logo' => $fileFactory->image('uploaded.png')],
        );
        $httpResponse = $this->post('/admin/received-document', $data);
        $httpResponse->assertSessionHasNoErrors();
        $receivedDocumentQuery = ReceivedDocument::where('reference_number', $data['reference_number']);
        $receivedDocument = $receivedDocumentQuery->sole();
        $uploaded = $receivedDocument->supplier_logo;
        $this->assertNotNull($uploaded);
        $disk->assertExists($uploaded);
        $this->assertNull($contact->fresh()->logo);
        unset($data['supplier_logo']);
        // Editing the saved form submits its copied supplier identity.
        $data['supplier_company_number'] = $receivedDocument->supplier_company_number;
        $data['supplier_registration_country'] = $receivedDocument->supplier_registration_country;
        $httpResponse = $this->put('/admin/received-document/' . $receivedDocument->id, $data);
        $httpResponse->assertSessionHasNoErrors();
        $this->assertSame($uploaded, $receivedDocument->fresh()->supplier_logo);
        $data['supplier_logo'] = $fileFactory->image('replaced.png');
        $httpResponse = $this->put('/admin/received-document/' . $receivedDocument->id, $data);
        $httpResponse->assertSessionHasNoErrors();
        $replaced = $receivedDocument->fresh()->supplier_logo;
        $this->assertNotNull($replaced);
        $this->assertNotSame($uploaded, $replaced);
        $disk->assertMissing($uploaded);
        unset($data['supplier_logo']);
        $data['remove_supplier_logo'] = '1';
        $httpResponse = $this->put('/admin/received-document/' . $receivedDocument->id, $data);
        $httpResponse->assertSessionHasNoErrors();
        $this->assertNull($receivedDocument->fresh()->supplier_logo);
        $disk->assertMissing($replaced);
        $this->assertNull($contact->fresh()->logo);
    }

    #[Test]
    public function an_upload_wins_over_a_contact_change_and_a_removal(): void
    {
        [$business] = $this->issuerOf($this->adminUser);
        $first = $this->supplierContact('first.png');
        $second = $this->supplierContact('second.png');
        $data = $this->receivedDocumentInput($business, ['contact_id' => $first->id]);
        $httpResponse = $this->post('/admin/received-document', $data);
        $httpResponse->assertSessionHasNoErrors();
        $receivedDocumentQuery = ReceivedDocument::where('reference_number', $data['reference_number']);
        $receivedDocument = $receivedDocumentQuery->sole();
        $contactCopy = $receivedDocument->supplier_logo;
        $fileFactory = UploadedFile::fake();
        $data['contact_id'] = $second->id;
        $data['supplier_logo'] = $fileFactory->image('uploaded.png');
        $httpResponse = $this->put('/admin/received-document/' . $receivedDocument->id, $data);
        $httpResponse->assertSessionHasNoErrors();
        $freshReceivedDocument = $receivedDocument->fresh();
        $uploaded = $freshReceivedDocument->supplier_logo;
        $this->assertNotNull($uploaded);
        $disk = Storage::disk('public');
        $this->assertNotSame(
            $disk->get($second->logo),
            $disk->get($uploaded),
        );
        $disk->assertMissing($contactCopy);
        // Editing the saved form submits its copied supplier identity.
        $data['supplier_company_number'] = $freshReceivedDocument->supplier_company_number;
        $data['supplier_registration_country'] = $freshReceivedDocument->supplier_registration_country;
        $data['supplier_logo'] = $fileFactory->image('replaced.png');
        $data['remove_supplier_logo'] = '1';
        $httpResponse = $this->put('/admin/received-document/' . $receivedDocument->id, $data);
        $httpResponse->assertSessionHasNoErrors();
        $replaced = $receivedDocument->fresh()->supplier_logo;
        $this->assertNotNull($replaced);
        $this->assertNotSame($uploaded, $replaced);
        $disk->assertMissing($uploaded);
        $this->assertSame(
            'second.png',
            $disk->get($second->logo),
        );
    }

    #[Test]
    public function rejects_an_invalid_one_off_logo(): void
    {
        [$business] = $this->issuerOf($this->adminUser);
        $fileFactory = UploadedFile::fake();
        $httpResponse = $this->post(
            '/admin/received-document',
            $this->receivedDocumentInput(
                $business,
                [
                    'supplier_logo' => $fileFactory->create(
                        'document.pdf',
                        10,
                        'application/pdf',
                    ),
                ],
            ),
        );
        $httpResponse->assertSessionHasErrors('supplier_logo');
    }

    #[Test]
    public function contact_upload_is_multipart_and_stores_a_source_logo(): void
    {
        $httpResponse = $this->get('/admin/contact/create');
        $httpResponse = $httpResponse->assertOk();
        $httpResponse->assertSee('enctype="multipart/form-data"', false);
        $userFactory = User::factory();
        $owner = $userFactory->create();
        $owner->assignRole(
            Role::findByName('frontend_user', 'web'),
        );
        $name = 'Contact with logo ' . uniqid();
        $fileFactory = UploadedFile::fake();
        $httpResponse = $this->post(
            '/admin/contact',
            [
                'user_id' => $owner->id,
                'name' => $name,
                'is_vat_payer' => '0',
                'logo' => $fileFactory->image('logo.png'),
            ],
        );
        $httpResponse = $httpResponse->assertSessionHasNoErrors();
        $httpResponse->assertRedirect();
        $contactQuery = Contact::where('name', $name);
        $contact = $contactQuery->sole();
        $this->assertNotNull($contact->logo);
        $disk = Storage::disk('public');
        $disk->assertExists($contact->logo);
        $httpResponse = $this->get('/admin/contact/' . $contact->id . '/edit');
        $httpResponse = $httpResponse->assertOk();
        $httpResponse->assertSee('enctype="multipart/form-data"', false);
        $first = $contact->logo;
        $httpResponse = $this->put(
            '/admin/contact/' . $contact->id,
            [
                'name' => $name,
                'is_vat_payer' => '0',
            ],
        );
        $httpResponse->assertSessionHasNoErrors();
        $this->assertSame($first, $contact->fresh()->logo);
        $httpResponse = $this->put(
            '/admin/contact/' . $contact->id,
            [
                'name' => $name,
                'is_vat_payer' => '0',
                'logo' => $fileFactory->image(
                    'replacement.png',
                    300,
                    120,
                ),
            ],
        );
        $httpResponse->assertSessionHasNoErrors();
        $second = $contact->fresh()->logo;
        $this->assertNotSame($first, $second);
        $disk->assertMissing($first);
        $disk->assertExists($second);
        $httpResponse = $this->put(
            '/admin/contact/' . $contact->id,
            [
                'name' => $name,
                'is_vat_payer' => '0',
                'remove_logo' => '1',
            ],
        );
        $httpResponse->assertSessionHasNoErrors();
        $this->assertNull($contact->fresh()->logo);
        $disk->assertMissing($second);
    }

    #[Test]
    public function a_failed_received_document_save_discards_both_the_logo_and_attachments(): void
    {
        $this->app->instance(
            ReceivedDocumentWriteRepositoryInterface::class,
            new class implements ReceivedDocumentWriteRepositoryInterface
            {
                public function findByIdForUpdate(ReceivedDocumentId $id, WriteScope $scope): ?ReceivedDocumentDTO
                {
                    throw new RuntimeException('Received document persistence failed');
                }

                public function create(
                    WriteScope $scope,
                    ReceivedDocumentWriteData $data,
                    DocumentParties $parties,
                    array $attachments,
                ): ReceivedDocumentDTO {
                    throw new RuntimeException('Received document persistence failed');
                }

                public function update(
                    ReceivedDocumentId $id,
                    WriteScope $scope,
                    ReceivedDocumentWriteData $data,
                    DocumentParties $parties,
                    array $attachments,
                ): ReceivedDocumentDTO {
                    throw new RuntimeException('Received document persistence failed');
                }

                public function delete(ReceivedDocumentId $id, WriteScope $scope): void
                {
                    throw new RuntimeException('Received document persistence failed');
                }
            },
        );
        [$business] = $this->issuerOf($this->adminUser);
        $fileFactory = UploadedFile::fake();
        $data = $this->receivedDocumentInput(
            $business,
            [
                'supplier_logo' => $fileFactory->image('supplier.png'),
                'attachments' => [$fileFactory->create(
                    'receipt.pdf',
                    12,
                    'application/pdf',
                )],
            ],
        );
        $httpResponse = $this->post('/admin/received-document', $data);
        $httpResponse->assertServerError();
        $disk = Storage::disk('public');
        $this->assertSame(
            [],
            $disk->allFiles(),
        );
        $disk = Storage::disk('documents');
        $this->assertSame(
            [],
            $disk->allFiles(),
        );
        $this->assertDatabaseMissing('received_documents', ['reference_number' => $data['reference_number']]);
    }

    private function sourceLogo(string $name): string
    {
        $path = 'sources/' . $name;
        $disk = Storage::disk('public');
        $disk->put($path, $name);

        return $path;
    }

    private function supplierContact(string $logo): Contact
    {
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(
            ['user_id' => $this->adminUser->id, 'logo' => $this->sourceLogo($logo)],
        );
        $addressFactory = Address::factory();
        $addressFactory->create(['business_id' => null, 'contact_id' => $contact->id]);

        return $contact;
    }

    private function assertOwnCopy(string $source, ?string $copy): void
    {
        $this->assertNotNull($copy);
        $this->assertNotSame($source, $copy);
        $this->assertStringStartsWith('documents/logos/', $copy);
        $disk = Storage::disk('public');
        $this->assertSame(
            $disk->get($source),
            $disk->get($copy),
        );
    }
}
