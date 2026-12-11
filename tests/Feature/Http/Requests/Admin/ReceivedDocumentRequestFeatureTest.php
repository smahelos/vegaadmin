<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Requests\Admin;

use App\Http\Requests\Admin\ReceivedDocumentRequest;
use App\Models\Contact;
use App\Models\ReceivedDocument;
use Illuminate\Http\UploadedFile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsInvoiceInput;
use Tests\Support\BuildsReceivedDocumentInput;
use Tests\TestCase;
use Tests\Traits\CreatesAdminTestEnvironment;

final class ReceivedDocumentRequestFeatureTest extends TestCase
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

    /** @return array<string, array{string, mixed}> */
    public static function invalidInput(): array
    {
        $fileFactory = UploadedFile::fake();

        return [
            'missing business' => ['business_id', null],
            'missing owner' => ['user_id', null],
            'missing name' => ['supplier_name', ''],
            'missing street' => ['supplier_street', ''],
            'missing city' => ['supplier_city', ''],
            'missing postal code' => ['supplier_postal_code', ''],
            'invalid country' => ['supplier_country', 'invalid'],
            'negative amount' => ['amount', '-1'],
            'excess decimals' => ['amount', '1.234'],
            'invalid currency' => ['currency', 'ABC'],
            'invalid category' => ['category_id', 99999999],
            'invalid date' => ['date', 'invalid'],
            'fake attachment path' => ['attachments', ['someone-else.pdf']],
            'office document attachment' => ['attachments', [$fileFactory->create('receipt.docx', 12)]],
            'gif attachment' => ['attachments', [$fileFactory->image('receipt.gif')]],
            'attachment over 10 MB' => ['attachments', [$fileFactory->create(
                'receipt.pdf',
                10241,
                'application/pdf',
            )]],
            'invalid account' => ['account_iban', 'invalid'],
        ];
    }

    #[Test]
    #[DataProvider('invalidInput')]
    public function rejects_invalid_document_input(string $field, mixed $value): void
    {
        [$business] = $this->issuerOf($this->adminUser);
        $httpResponse = $this->post(
            '/admin/received-document',
            $this->receivedDocumentInput($business, [$field => $value]),
        );
        $httpResponse->assertSessionHasErrors($field === 'attachments' ? 'attachments.0' : $field);
    }

    #[Test]
    public function a_received_document_with_a_contact_keeps_an_uploaded_supplier_logo(): void
    {
        [$business] = $this->issuerOf($this->adminUser);
        $contactFactory = Contact::factory();
        $contact = $contactFactory->create(['user_id' => $this->adminUser->id]);
        $fileFactory = UploadedFile::fake();
        $request = ReceivedDocumentRequest::create(
            '/admin/received-document',
            'POST',
            $this->receivedDocumentInput($business, ['contact_id' => $contact->id]),
            [],
            ['supplier_logo' => $fileFactory->image('logo.png')],
        );
        $request->setContainer($this->app);
        $request->setRedirector(
            app('redirect'),
        );
        $request->validateResolved();

        $writeData = $request->toWriteData();

        $this->assertSame('logo.png', $writeData->supplierLogo?->originalName);
    }

    #[Test]
    public function a_received_document_can_be_created_without_an_account(): void
    {
        [$business] = $this->issuerOf($this->adminUser);
        $data = $this->receivedDocumentInput($business);
        $httpResponse = $this->post('/admin/received-document', $data);
        $httpResponse->assertSessionHasNoErrors();
        $this->assertDatabaseHas(
            'received_documents',
            [
                'reference_number' => $data['reference_number'],
                'bank_account_id' => null,
                'account_number' => null,
            ],
        );
    }

    #[Test]
    public function updating_requires_the_complete_document(): void
    {
        $receivedDocumentFactory = ReceivedDocument::factory();
        $receivedDocument = $receivedDocumentFactory->create(['user_id' => $this->adminUser->id]);
        $httpResponse = $this->put('/admin/received-document/' . $receivedDocument->id, ['description' => 'Changed']);
        $httpResponse->assertSessionHasErrors([
            'business_id',
            'supplier_name',
        ]);
    }
}
