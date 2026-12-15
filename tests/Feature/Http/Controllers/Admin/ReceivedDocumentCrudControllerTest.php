<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Admin;

use App\Domain\Party\DTO\DocumentParties;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentWriteRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentWriteData;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentId;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedInvoice;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedTaxDocument;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Tax\ValueObjects\VatLine;
use App\Domain\User\Enums\Permission;
use App\Infrastructure\Persistence\Eloquent\ReceivedDocument\Repositories\EloquentReceivedDocumentRepository;
use App\Models\Business;
use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentCategory;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\BuildsBackendUsers;
use Tests\Support\BuildsInvoiceInput;
use Tests\Support\BuildsParties;
use Tests\Support\BuildsReceivedDocuments;
use Tests\Support\RunsUseCases;
use Tests\TestCase;
use Tests\Traits\CreatesAdminTestEnvironment;

/**
 * The admin reads and deletes received documents; the owner creates them in the frontend (D-051, point 9), so the
 * documents here come from CreateReceivedDocument.
 */
final class ReceivedDocumentCrudControllerTest extends TestCase
{
    use BuildsBackendUsers;
    use BuildsInvoiceInput;
    use BuildsParties;
    use BuildsReceivedDocuments;
    use CreatesAdminTestEnvironment;
    use RunsUseCases;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAdminTestEnvironment();
        $this->actingAs($this->adminUser, 'backpack');
        Storage::fake('documents');
        Storage::fake('public');
    }

    #[Test]
    public function the_list_shows_the_type_number_supplier_date_total_and_owner(): void
    {
        $owner = $this->frontendUser();
        $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $this->businessOf($owner),
                $this->receivedInvoice($owner),
            ),
        );
        $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $this->businessOf($owner),
                $this->otherExpense($owner, '45.60'),
            ),
        );

        $httpResponse = $this->post(
            '/admin/received-document/search?user_id=' . $owner->id,
            [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
            ],
        );

        $httpResponse = $httpResponse->assertOk();
        $httpResponse->assertJsonPath('recordsFiltered', 2);
        $rows = json_encode(
            $httpResponse->json('data'),
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );
        $taxPointDate = CarbonImmutable::parse('2026-01-01');
        $taxPointDate = $taxPointDate->locale(App::getLocale());
        $expenseDate = CarbonImmutable::parse('2026-01-15');
        $expenseDate = $expenseDate->locale(App::getLocale());
        $format = config('backpack.ui.default_date_format');
        foreach (
            [
                __('received_documents.types.received_invoice'),
                __('received_documents.types.other_expense'),
                'FV-2026-001',
                'One-off supplier',
                $taxPointDate->isoFormat($format),
                $expenseDate->isoFormat($format),
                '1,210.00',
                '45.60',
                $owner->name,
            ] as $text
        ) {
            $this->assertStringContainsString($text, $rows);
        }
    }

    #[Test]
    public function the_list_search_skips_the_derived_date_column(): void
    {
        $owner = $this->frontendUser();
        $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $this->businessOf($owner),
                $this->receivedInvoice($owner),
            ),
        );

        $httpResponse = $this->post(
            '/admin/received-document/search?user_id=' . $owner->id,
            [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
                'search' => ['value' => '2026-01-01'],
            ],
        );

        $httpResponse = $httpResponse->assertOk();
        $httpResponse->assertJsonPath('recordsFiltered', 0);
    }

    #[Test]
    public function the_detail_shows_the_dates_flags_vat_summary_and_lines_with_their_categories(): void
    {
        $owner = $this->frontendUser();
        $created = $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $this->businessOf($owner),
                $this->receivedInvoice($owner),
            ),
        );
        $categoryQuery = ReceivedDocumentCategory::where('user_id', $owner->id);

        $httpResponse = $this->get(
            '/admin/received-document/' . $created->id->value . '/show',
        );

        $httpResponse = $httpResponse->assertOk();
        $httpResponse->assertSeeInOrder(
            [
                __('received_documents.types.received_invoice'),
                'One-off supplier',
                'FV-2026-001',
                __('received_documents.fields.vat_lines'),
                '21.00',
                '1000.00',
                '210.00',
                __('received_documents.fields.lines'),
                'Office supplies',
                $categoryQuery->value('name'),
                '1000.00',
            ],
        );
    }

    #[Test]
    public function the_admin_can_neither_create_nor_edit_a_received_document(): void
    {
        $receivedDocument = $this->receivedDocumentWithFiles();

        // Only the delete route has the path of /create, as its id
        $httpResponse = $this->get('/admin/received-document/create');
        $httpResponse->assertMethodNotAllowed();
        $httpResponse = $this->get(
            '/admin/received-document/' . $receivedDocument->id . '/edit',
        );
        $httpResponse->assertNotFound();
        $httpResponse = $this->post('/admin/received-document', []);
        $httpResponse->assertMethodNotAllowed();
        $httpResponse = $this->put('/admin/received-document/' . $receivedDocument->id, []);
        $httpResponse->assertMethodNotAllowed();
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
        $copy = $this->receivedDocumentWithFiles();
        $this->assertNotSame($receivedDocument->attachments, $copy->attachments);

        $httpResponse = $this->delete('/admin/received-document/' . $receivedDocument->id);

        $httpResponse->assertOk();
        $disk = Storage::disk('documents');
        $disk->assertExists($copy->attachments[0]);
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
    public function guests_and_admins_without_permission_cannot_read_or_delete_received_documents_and_viewing_allows_no_delete(): void
    {
        $receivedDocument = $this->receivedDocumentWithFiles();
        $urls = [
            '/admin/received-document',
            '/admin/received-document/' . $receivedDocument->id . '/show',
        ];
        $auth = auth('backpack');
        $auth->logout();
        foreach ($urls as $url) {
            $httpResponse = $this->get($url);
            $httpResponse->assertRedirect(
                route('backpack.auth.login'),
            );
        }
        $httpClient = $this->actingAs($this->regularUser, 'backpack');
        foreach ($urls as $url) {
            $httpResponse = $httpClient->get($url);
            $httpResponse->assertForbidden();
        }
        $httpResponse = $httpClient->delete('/admin/received-document/' . $receivedDocument->id);
        $httpResponse->assertForbidden();
        $httpClient = $this->actingAs(
            $this->backendUser(Permission::RECEIVED_DOCUMENT_VIEW),
            'backpack',
        );
        $httpResponse = $httpClient->delete('/admin/received-document/' . $receivedDocument->id);
        $httpResponse->assertForbidden();
        $this->assertModelExists($receivedDocument);
    }

    /** A received invoice of 1 210 CZK with one line at 21 % in a new category of the owner. */
    private function receivedInvoice(User $owner): ReceivedInvoice
    {
        $base = Money::fromString('1000.00', Currency::CZK);

        return new ReceivedInvoice(
            ReceivedTaxDocument::withVat(
                'FV-2026-001',
                new DateTimeImmutable('2026-01-03'),
                new DateTimeImmutable('2026-01-01'),
                new DateTimeImmutable('2026-01-05'),
                [new VatLine(
                    '21',
                    $base,
                    Money::fromString('210.00', Currency::CZK),
                )],
                [$this->receivedDocumentLine(
                    $this->categoryOf($owner),
                    '21',
                    $base,
                )],
            ),
            new DateTimeImmutable('2026-01-17'),
        );
    }

    private function businessOf(User $owner): Business
    {
        [$business] = $this->issuerOf($owner);

        return $business;
    }

    private function receivedDocumentWithFiles(): ReceivedDocument
    {
        $owner = $this->frontendUser();
        $created = $this->createReceivedDocument(
            $owner,
            $this->receivedDocumentData(
                $this->businessOf($owner),
                $this->otherExpense($owner),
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
        $receivedDocument = ReceivedDocument::findOrFail($created->id->value);
        $disk = Storage::disk('documents');
        $disk->assertExists($receivedDocument->attachments[0]);
        $disk = Storage::disk('public');
        $this->assertNotNull($receivedDocument->supplier_logo);
        $disk->assertExists($receivedDocument->supplier_logo);

        return $receivedDocument;
    }
}
