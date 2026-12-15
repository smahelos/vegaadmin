<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Seeders;

use App\Application\Invoice\Commands\CreateCorrectiveDocument;
use App\Application\Invoice\Contracts\InvoicePdfRendererInterface;
use App\Application\Invoice\Queries\GetCorrectiveDocumentCreateForm;
use App\Domain\Invoice\Enums\DocumentType;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\ReceivedDocument\Enums\ReceivedDocumentType;
use App\Domain\User\ValueObjects\UserId;
use App\Infrastructure\Authorization\PermissionCatalog;
use App\Infrastructure\Persistence\Eloquent\Invoice\Mappers\EloquentInvoiceMapper;
use App\Models\Business;
use App\Models\Contact;
use App\Models\CorrectiveDocument;
use App\Models\IssuedDocument;
use App\Models\IssuedDocumentLine;
use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentLine;
use App\Models\User;
use Database\Seeders\DevelopmentDataSeeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\Fakes\Invoice\FixedInvoicePdfRenderer;
use Tests\Support\RunsUseCases;
use Tests\TestCase;

final class DevelopmentDataSeederTest extends TestCase
{
    use RunsUseCases;

    protected function setUp(): void
    {
        parent::setUp();

        // Rendering a PDF for every seeded invoice would take longer than the test time limit
        $this->app->instance(InvoicePdfRendererInterface::class, new FixedInvoicePdfRenderer);
    }

    #[Test]
    public function creates_every_account_with_its_role_and_the_shared_password(): void
    {
        $this->seed(DevelopmentDataSeeder::class);

        foreach (DevelopmentDataSeeder::ACCOUNTS as $email => $account) {
            $userQuery = User::where('email', $email);
            $user = $userQuery->firstOrFail();
            $this->assertTrue(
                Hash::check(DevelopmentDataSeeder::PASSWORD, $user->password),
                $email,
            );
            $this->assertTrue(
                $user->hasRole($account['role'], $account['guard']),
                $email,
            );
        }
    }

    #[Test]
    public function gives_every_frontend_account_businesses_contacts_and_received_documents_within_its_limits(): void
    {
        $this->seed(DevelopmentDataSeeder::class);

        foreach (DevelopmentDataSeeder::ACCOUNTS as $email => $account) {
            $userQuery = User::where('email', $email);
            $user = $userQuery->firstOrFail();
            $businesses = Business::where('user_id', $user->id);

            if ($account['guard'] === PermissionCatalog::BACKPACK) {
                $this->assertFalse($businesses->exists(), $email);
                $receivedDocumentQuery = ReceivedDocument::where('user_id', $user->id);
                $this->assertSame(
                    0,
                    $receivedDocumentQuery->count(),
                    $email,
                );

                continue;
            }

            $default = Business::findOrFail($user->default_business_id);
            $this->assertNull($default->archived_at, $email);
            $this->assertNotNull($default->default_bank_account_id, $email);
            $businessQuery = Business::where('user_id', $user->id);
            $businessQuery->whereNull('archived_at');
            $this->assertSame(
                2,
                $businessQuery->count(),
                $email,
            );
            $businessQuery = Business::where('user_id', $user->id);
            $businessQuery->whereNotNull('archived_at');
            $this->assertTrue(
                $businessQuery->exists(),
                $email,
            );
            $contactQuery = Contact::where('user_id', $user->id);
            $contactQuery->whereNull('archived_at');
            $this->assertLessThanOrEqual(
                16,
                $contactQuery->count(),
                $email,
            );
            $contactQuery = Contact::where('user_id', $user->id);
            $contactQuery->whereNotNull('archived_at');
            $this->assertTrue(
                $contactQuery->exists(),
                $email,
            );

            $receivedDocumentQuery = ReceivedDocument::where('user_id', $user->id);
            $receivedDocuments = $receivedDocumentQuery->get();
            $types = $receivedDocuments->map(
                fn (ReceivedDocument $receivedDocument): string => $receivedDocument->type->value,
            );
            $types = $types->unique();
            $this->assertEqualsCanonicalizing(
                array_column(ReceivedDocumentType::cases(), 'value'),
                $types->all(),
                $email,
            );
            $lineQuery = ReceivedDocumentLine::whereIn('document_id', $receivedDocuments->modelKeys());
            $lineQuery->distinct();
            $this->assertSame(
                $receivedDocuments->count(),
                $lineQuery->count('document_id'),
                $email,
            );
            $this->assertTrue(
                $receivedDocuments->every(
                    fn (ReceivedDocument $receivedDocument): bool => $receivedDocument->business_id === $default->id,
                ),
                $email,
            );
            $this->assertTrue(
                $receivedDocuments->contains(
                    fn (ReceivedDocument $receivedDocument): bool => $receivedDocument->contact_id !== null && $receivedDocument->bank_account_id !== null,
                ),
                $email,
            );
            $this->assertTrue(
                $receivedDocuments->contains(
                    fn (ReceivedDocument $receivedDocument): bool => $receivedDocument->contact_id === null,
                ),
                $email,
            );
            // Dated when paid, so the seeded received documents leave the current month's quota free
            $this->assertFalse(
                $receivedDocuments->contains(
                    fn (ReceivedDocument $receivedDocument): bool => $receivedDocument->created_at->greaterThan(
                        ($receivedDocument->tax_point_date ?? $receivedDocument->expense_date)->endOfDay(),
                    ),
                ),
                $email,
            );
        }
    }

    #[Test]
    public function gives_every_frontend_account_one_draft_and_numbered_issued_invoices_whose_lines_sum_to_their_total(): void
    {
        $this->seed(DevelopmentDataSeeder::class);
        $invoiceMapper = app(EloquentInvoiceMapper::class);

        foreach (DevelopmentDataSeeder::ACCOUNTS as $email => $account) {
            $userQuery = User::where('email', $email);
            $user = $userQuery->firstOrFail();
            $documentQuery = IssuedDocument::where('user_id', $user->id);
            $documents = $documentQuery->get();

            if ($account['guard'] === PermissionCatalog::BACKPACK) {
                $this->assertCount(
                    0,
                    $documents,
                    $email,
                );

                continue;
            }

            $invoices = $documents->filter(
                fn (IssuedDocument $document): bool => $document->type === DocumentType::INVOICE,
            );
            // A returned line and an additional charge, issued from the same series as the invoices
            $corrections = $documents->filter(
                fn (IssuedDocument $document): bool => $document->type === DocumentType::CORRECTIVE_DOCUMENT,
            );
            $this->assertCount(
                2,
                $corrections->whereNotNull('pdf_path'),
                $email,
            );
            $allNumbers = $documents->whereNotNull('number');
            $allNumbers = $allNumbers->pluck('number');
            $uniqueAllNumbers = $allNumbers->unique();
            $this->assertSame(
                $allNumbers->count(),
                $uniqueAllNumbers->count(),
                $email,
            );

            $drafts = $invoices->whereNull('issued_at');
            $this->assertCount(
                1,
                $drafts,
                $email,
            );
            $draft = $drafts->first();
            $this->assertNull($draft->number, $email);
            $issued = $invoices->whereNotNull('issued_at');
            $this->assertNotEmpty($issued, $email);
            $numbers = $issued->map(
                fn (IssuedDocument $invoice): string => $invoice->number,
            );
            $uniqueNumbers = $numbers->unique();
            $this->assertSame(
                $numbers->count(),
                $uniqueNumbers->count(),
                $email,
            );
            $oneOff = $invoices->whereNull('contact_id');
            $this->assertCount(
                2,
                $oneOff,
                $email,
            );
            foreach ($issued as $invoice) {
                $this->assertSame(
                    $invoice->issue_date->format('Y'),
                    substr(
                        $invoice->number,
                        0,
                        4,
                    ),
                    $email,
                );
                $invoice->load('lines');
                $this->assertTrue($invoice->lines->isNotEmpty(), $email);
                $dto = $invoiceMapper->toDto($invoice);
                $totals = $dto->totals;
                $total = $totals->total();
                $this->assertTrue(
                    $total->equals($dto->totalAmount),
                    $email,
                );
            }
            // Dated when issued, so the seeded invoices leave the current month's quota free
            $this->assertFalse(
                $issued->contains(
                    fn (IssuedDocument $invoice): bool => $invoice->issued_at->greaterThan($invoice->issue_date->endOfDay()),
                ),
                $email,
            );
        }
    }

    #[Test]
    public function running_it_again_recreates_the_same_data(): void
    {
        $this->seed(DevelopmentDataSeeder::class);
        $userQuery = User::whereIn(
            'email',
            array_keys(DevelopmentDataSeeder::ACCOUNTS),
        );
        $users = $userQuery->pluck('id');
        $first = $this->seededData($users->all());
        $this->correctAddedLine();

        $this->seed(DevelopmentDataSeeder::class);

        $userQuery = User::whereIn(
            'email',
            array_keys(DevelopmentDataSeeder::ACCOUNTS),
        );
        $this->assertSame(
            count(DevelopmentDataSeeder::ACCOUNTS),
            $userQuery->count(),
        );
        $this->assertSame(
            $first,
            $this->seededData($users->all()),
        );
        $invoiceQuery = IssuedDocument::whereIn('user_id', $users);
        $invoiceQuery->whereNotNull('pdf_path');
        $disk = Storage::disk('documents');
        $paths = $invoiceQuery->pluck('pdf_path');
        $this->assertEqualsCanonicalizing(
            $paths->all(),
            $disk->allFiles(),
        );
    }

    #[Test]
    public function refuses_to_run_outside_local_development(): void
    {
        $this->app['env'] = 'staging';

        $this->expectException(RuntimeException::class);

        $seeder = $this->app->make(DevelopmentDataSeeder::class);
        $seeder->run();
    }

    /** A draft that changes the line a seeded correction added: reseeding deletes a reference between corrections. */
    private function correctAddedLine(): void
    {
        $lineQuery = IssuedDocumentLine::where('name', 'Doprava');
        $added = $lineQuery->firstOrFail();
        $correction = CorrectiveDocument::findOrFail($added->document_id);
        $invoice = IssuedDocument::findOrFail($correction->invoice_id);
        $owner = UserId::fromInt($invoice->user_id);
        $form = $this->runAs(
            $owner,
            new GetCorrectiveDocumentCreateForm(
                $owner,
                InvoiceId::fromInt($invoice->id),
            ),
        );
        $this->runAs(
            $owner,
            new CreateCorrectiveDocument(
                $owner,
                InvoiceId::fromInt($invoice->id),
                'Vrácení dopravy',
                $form->invoice->parties->customer,
                false,
                $form->state->quantitiesAfter([]),
                [$added->id => '0'],
                [],
            ),
        );
    }

    /**
     * @param  list<int>  $userIds
     * @return array<string, list<mixed>>
     */
    private function seededData(array $userIds): array
    {
        $businessQuery = Business::whereIn('user_id', $userIds);
        $businessQuery->orderBy('name');
        $businessValues = $businessQuery->pluck('name');
        $contactQuery = Contact::whereIn('user_id', $userIds);
        $contactQuery->orderBy('name');
        $contactValues = $contactQuery->pluck('name');
        $receivedDocumentQuery = ReceivedDocument::whereIn('user_id', $userIds);
        $receivedDocumentQuery->orderBy('type');
        $receivedDocumentQuery->orderBy('tax_point_date');
        $receivedDocumentQuery->orderBy('expense_date');
        $receivedDocumentQuery->orderBy('total');
        $receivedDocumentValues = $receivedDocumentQuery->pluck('total');
        $invoiceQuery = IssuedDocument::whereIn('user_id', $userIds);
        $invoiceQuery->orderBy('user_id');
        $invoiceQuery->orderBy('number');
        $invoiceValues = $invoiceQuery->pluck('total');

        return [
            'businesses' => $businessValues->all(),
            'contacts' => $contactValues->all(),
            'received_documents' => $receivedDocumentValues->all(),
            'invoices' => $invoiceValues->all(),
        ];
    }
}
