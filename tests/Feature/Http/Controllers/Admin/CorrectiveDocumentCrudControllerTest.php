<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Admin;

use App\Domain\Invoice\Enums\DocumentType;
use App\Models\Business;
use App\Models\IssuedDocument;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsBackendUsers;
use Tests\Support\BuildsIssuedInvoices;
use Tests\Support\BuildsParties;
use Tests\Support\RunsUseCases;
use Tests\TestCase;
use Tests\Traits\CreatesAdminTestEnvironment;

/**
 * The admin shows corrective documents read-only and downloads their stored PDFs (PRD issued documents, section 7).
 */
final class CorrectiveDocumentCrudControllerTest extends TestCase
{
    use BuildsBackendUsers;
    use BuildsIssuedInvoices;
    use BuildsParties;
    use CreatesAdminTestEnvironment;
    use RunsUseCases;

    #[Test]
    public function lists_shows_and_downloads_an_issued_correction_and_offers_no_writes(): void
    {
        $this->setUpAdminTestEnvironment();
        $owner = $this->frontendUser();
        $businessFactory = Business::factory();
        $business = $businessFactory->create(['user_id' => $owner->id]);
        $invoice = $this->issuedInvoiceOf(
            $owner,
            $business,
            [[
                'Konzultace',
                '2',
                '100',
                '0',
            ]],
        );
        $document = $this->correctionDraftOf($owner, $invoice);
        $this->issueCorrection(
            $owner,
            $document,
            '20260002',
        );
        $draft = $this->correctionDraftOf($owner, $invoice);
        $this->actingAs($this->adminUser, 'backpack');

        $response = $this->postJson(
            '/admin/corrective-document/search',
            [
                'draw' => 1,
                'start' => 0,
                'length' => 10,
            ],
        );
        $response->assertOk();
        // The total counts only corrective documents, not the invoices in the same table; seeded data may hold others
        $documentQuery = IssuedDocument::query();
        $documentQuery->where('type', DocumentType::CORRECTIVE_DOCUMENT->value);
        $response->assertJsonPath('recordsTotal', $documentQuery->count());
        $this->assertStringContainsString('20260002', (string) $response->getContent());

        $response = $this->get(
            '/admin/corrective-document/' . $document->id->value . '/show',
        );
        $response->assertOk();
        $response->assertSee('Vrácení zboží');
        $response->assertSee('20260001');

        $response = $this->get(
            route('admin.corrective-documents.download', ['id' => $document->id->value]),
        );
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());

        // A draft has no stored PDF
        $response = $this->get(
            route('admin.corrective-documents.download', ['id' => $draft->id->value]),
        );
        $response->assertNotFound();

        foreach (['/create', '/' . $document->id->value . '/edit'] as $path) {
            $response = $this->get('/admin/corrective-document' . $path);
            $this->assertContains($response->status(), [403, 404]);
        }
        $response = $this->delete('/admin/corrective-document/' . $document->id->value);
        $this->assertContains($response->status(), [
            403,
            404,
            405,
        ]);
    }

    #[Test]
    public function an_admin_without_the_permission_cannot_download_a_pdf(): void
    {
        $this->setUpAdminTestEnvironment();
        $owner = $this->frontendUser();
        $businessFactory = Business::factory();
        $business = $businessFactory->create(['user_id' => $owner->id]);
        $invoice = $this->issuedInvoiceOf(
            $owner,
            $business,
            [[
                'Konzultace',
                '2',
                '100',
                '0',
            ]],
        );
        $document = $this->correctionDraftOf($owner, $invoice);
        $this->issueCorrection(
            $owner,
            $document,
            '20260002',
        );
        $this->actingAs($this->backendUser(), 'backpack');

        $response = $this->get(
            route('admin.corrective-documents.download', ['id' => $document->id->value]),
        );

        $response->assertForbidden();
    }
}
