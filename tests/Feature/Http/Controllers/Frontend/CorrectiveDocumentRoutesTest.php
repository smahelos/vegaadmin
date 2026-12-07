<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Controllers\Frontend;

use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\Enums\InvoiceStatus;
use App\Models\Business;
use App\Models\IssuedDocument;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsIssuedInvoices;
use Tests\Support\BuildsParties;
use Tests\Support\RunsUseCases;
use Tests\TestCase;

/**
 * Who may call the routes of corrective documents. The form and the issue dialog are Livewire components
 * (`CorrectiveDocumentFormTest`).
 */
final class CorrectiveDocumentRoutesTest extends TestCase
{
    use BuildsIssuedInvoices;
    use BuildsParties;
    use RunsUseCases;

    private User $owner;

    private IssuedDocument $invoice;

    private CorrectiveDocumentDTO $draft;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->frontendUser();
        $businessFactory = Business::factory();
        $business = $businessFactory->create(['user_id' => $this->owner->id]);
        $this->invoice = $this->issuedInvoiceOf(
            $this->owner,
            $business,
            [[
                'Konzultace',
                '2',
                '100',
                '0',
            ]],
        );
        $this->draft = $this->correctionDraftOf($this->owner, $this->invoice);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function routes(): array
    {
        return [
            'create' => ['GET', 'frontend.corrective-documents.create'],
            'show' => ['GET', 'frontend.corrective-documents.show'],
            'edit' => ['GET', 'frontend.corrective-documents.edit'],
            'download' => ['GET', 'frontend.corrective-documents.download'],
            'delete' => ['DELETE', 'frontend.corrective-documents.destroy'],
        ];
    }

    #[Test]
    #[DataProvider('routes')]
    public function a_guest_is_not_authenticated(string $method, string $route): void
    {
        $response = $this->json(
            $method,
            $this->url($route),
        );

        $response->assertUnauthorized();
    }

    #[Test]
    #[DataProvider('routes')]
    public function a_user_without_the_permission_is_forbidden(string $method, string $route): void
    {
        $userFactory = User::factory();

        $httpClient = $this->actingAs($userFactory->create(), 'web');
        $response = $httpClient->json(
            $method,
            $this->url($route),
        );

        $response->assertForbidden();
        $this->assertDatabaseHas('issued_documents', ['id' => $this->draft->id->value]);
    }

    #[Test]
    #[DataProvider('routes')]
    public function another_users_document_is_not_found(string $method, string $route): void
    {
        $httpClient = $this->actingAs($this->frontendUser(), 'web');
        $response = $httpClient->json(
            $method,
            $this->url($route),
        );

        $response->assertNotFound();
        $this->assertDatabaseHas('issued_documents', ['id' => $this->draft->id->value]);
    }

    #[Test]
    public function the_owner_opens_the_form_detail_and_preview_of_a_draft(): void
    {
        $httpClient = $this->actingAs($this->owner, 'web');

        foreach (
            [
                'create',
                'show',
                'edit',
            ] as $action
        ) {
            $response = $httpClient->get(
                $this->url('frontend.corrective-documents.' . $action),
            );
            $response->assertOk();
        }
        $response = $httpClient->get(
            $this->url('frontend.corrective-documents.download'),
        );
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
    }

    #[Test]
    public function the_owner_deletes_a_draft_and_returns_to_the_invoice(): void
    {
        $httpClient = $this->actingAs($this->owner, 'web');

        $response = $httpClient->delete(
            $this->url('frontend.corrective-documents.destroy'),
        );

        $response->assertRedirect(
            route('frontend.invoice.show', ['locale' => 'cs', 'id' => $this->invoice->id]),
        );
        $response->assertSessionHas('success');
        $this->assertDatabaseMissing('issued_documents', ['id' => $this->draft->id->value]);
    }

    #[Test]
    public function a_draft_invoice_cannot_be_corrected(): void
    {
        $documentFactory = IssuedDocument::factory();
        $draftFactory = $documentFactory->draft();
        $draftInvoice = $draftFactory->create(['user_id' => $this->owner->id]);

        $httpClient = $this->actingAs($this->owner, 'web');
        $response = $httpClient->get(
            route('frontend.corrective-documents.create', ['locale' => 'cs', 'invoice' => $draftInvoice->id]),
        );

        $response->assertRedirect(
            route('frontend.invoice.show', ['locale' => 'cs', 'id' => $draftInvoice->id]),
        );
        $response->assertSessionHas(
            'error',
            __('corrective_documents.messages.invoice_not_issued'),
        );
    }

    #[Test]
    public function an_issued_correction_opens_its_detail_instead_of_the_form(): void
    {
        $this->issueCorrection(
            $this->owner,
            $this->draft,
            '20260002',
        );

        $httpClient = $this->actingAs($this->owner, 'web');
        $response = $httpClient->get(
            $this->url('frontend.corrective-documents.edit'),
        );

        $response->assertRedirect(
            $this->url('frontend.corrective-documents.show'),
        );
        $response->assertSessionHas(
            'error',
            __('corrective_documents.messages.issued_locked'),
        );
    }

    #[Test]
    public function the_invoice_detail_lists_its_corrections(): void
    {
        $httpClient = $this->actingAs($this->owner, 'web');

        $response = $httpClient->get(
            route('frontend.invoice.show', ['locale' => 'cs', 'id' => $this->invoice->id]),
        );

        $response->assertOk();
        $response->assertSee(
            __('corrective_documents.titles.draft'),
        );
        $response->assertSee(
            $this->url('frontend.corrective-documents.show'),
            false,
        );
        $response->assertSee(
            route('frontend.corrective-documents.create', ['locale' => 'cs', 'invoice' => $this->invoice->id]),
            false,
        );
    }

    #[Test]
    public function the_invoice_detail_shows_the_amount_owed_and_the_fully_corrected_label(): void
    {
        $httpClient = $this->actingAs($this->owner, 'web');
        $url = route('frontend.invoice.show', ['locale' => 'cs', 'id' => $this->invoice->id]);

        // A draft correction does not count yet
        $response = $httpClient->get($url);
        $response->assertSee(
            __('invoices.fields.amount_owed'),
        );
        $response->assertDontSee(
            __('invoices.statuses.fully_corrected'),
        );

        $this->issueCorrection(
            $this->owner,
            $this->draft,
            '20260002',
        );
        $response = $httpClient->get($url);
        $response->assertSee(
            __('invoices.statuses.fully_corrected'),
        );
        // The status item agrees with the badge
        $response->assertDontSee(
            __('invoices.statuses.pending'),
        );

        // The paid status stands for the whole case, so nothing is shown as owed
        $invoiceQuery = IssuedDocument::whereKey($this->invoice->id);
        $invoiceQuery->update(['payment_status' => InvoiceStatus::PAID->value]);
        $response = $httpClient->get($url);
        $response->assertDontSee(
            __('invoices.fields.amount_owed'),
        );
    }

    private function url(string $route): string
    {
        if ($route === 'frontend.corrective-documents.create') {
            return route($route, ['locale' => 'cs', 'invoice' => $this->invoice->id]);
        }

        return route($route, ['locale' => 'cs', 'document' => $this->draft->id->value]);
    }
}
