<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Admin;

use App\Application\ReceivedDocument\Presenters\ReceivedDocumentPresenter;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentCategory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsInvoiceInput;
use Tests\Support\BuildsParties;
use Tests\Support\BuildsReceivedDocuments;
use Tests\Support\RunsUseCases;
use Tests\TestCase;
use Tests\Traits\CreatesAdminTestEnvironment;

/**
 * The admin only reads received documents; the owner creates and deletes them in the frontend (D-051, point 9), so
 * the documents here come from CreateReceivedDocument.
 */
final class ReceivedDocumentCrudControllerTest extends TestCase
{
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
                e($owner->name),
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
        $presenter = $this->app->make(ReceivedDocumentPresenter::class);

        $httpResponse = $this->get(
            '/admin/received-document/' . $created->id->value . '/show',
        );

        // The admin request sets the locale the page renders in
        $locale = App::getLocale();
        $base = $presenter->amount(
            Money::fromString('1000.00', Currency::CZK),
            $locale,
        );

        $httpResponse = $httpResponse->assertOk();
        $httpResponse->assertSeeInOrder(
            [
                __('received_documents.types.received_invoice'),
                'One-off supplier',
                'FV-2026-001',
                __('received_documents.fields.vat_lines'),
                $presenter->rate('21.00', $locale) . ' %',
                $base,
                $presenter->amount(
                    Money::fromString('210.00', Currency::CZK),
                    $locale,
                ),
                __('received_documents.fields.total'),
                $presenter->amount(
                    Money::fromString('1210.00', Currency::CZK),
                    $locale,
                ),
                __('received_documents.fields.lines'),
                'Office supplies',
                $categoryQuery->value('name'),
                $presenter->rate('21.00', $locale) . ' %',
                $base,
            ],
        );
    }

    #[Test]
    public function the_admin_can_neither_create_edit_nor_delete_a_received_document(): void
    {
        $receivedDocument = $this->receivedDocumentWithFiles();

        $httpResponse = $this->get('/admin/received-document/create');
        $httpResponse->assertNotFound();
        $httpResponse = $this->get(
            '/admin/received-document/' . $receivedDocument->id . '/edit',
        );
        $httpResponse->assertNotFound();
        $httpResponse = $this->post('/admin/received-document', []);
        $httpResponse->assertMethodNotAllowed();
        $httpResponse = $this->put('/admin/received-document/' . $receivedDocument->id, []);
        $httpResponse->assertNotFound();
        $httpResponse = $this->delete('/admin/received-document/' . $receivedDocument->id);
        $httpResponse->assertNotFound();
        $this->assertModelExists($receivedDocument);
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
    public function guests_and_admins_without_permission_cannot_read_received_documents(): void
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
    }
}
