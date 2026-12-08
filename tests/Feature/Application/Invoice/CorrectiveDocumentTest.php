<?php

declare(strict_types=1);

namespace Tests\Feature\Application\Invoice;

use App\Application\Invoice\Commands\CreateCorrectiveDocument;
use App\Application\Invoice\Commands\DeleteCorrectiveDocument;
use App\Application\Invoice\Commands\IssueCorrectiveDocument;
use App\Application\Invoice\Commands\UpdateCorrectiveDocument;
use App\Application\Invoice\Queries\GetCorrectiveDocumentCreateForm;
use App\Domain\Invoice\Contracts\CorrectiveDocumentWriteRepositoryInterface;
use App\Domain\Invoice\DTO\CorrectiveDocumentDTO;
use App\Domain\Invoice\DTO\CorrectiveLineWriteData;
use App\Domain\Invoice\Exceptions\CorrectionBelowZeroException;
use App\Domain\Invoice\Exceptions\InvoiceIssuedException;
use App\Domain\Invoice\Exceptions\InvoiceNotIssuedException;
use App\Domain\Invoice\Exceptions\InvoiceNumberTakenException;
use App\Domain\Invoice\Exceptions\NonPayerVatRateException;
use App\Domain\Invoice\ValueObjects\CorrectiveDocumentId;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\Invoice\ValueObjects\InvoiceNumber;
use App\Domain\Party\DTO\DocumentPartyDTO;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Unit\Enums\Unit;
use App\Models\Business;
use App\Models\IssuedDocument;
use App\Models\IssuedDocumentLine;
use App\Models\User;
use DateTimeImmutable;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\BuildsIssuedInvoices;
use Tests\Support\BuildsParties;
use Tests\Support\Fakes\Invoice\PdfRefusingCorrectiveDocumentRepository;
use Tests\Support\RunsUseCases;
use Tests\TestCase;

/**
 * Corrective documents (PRD issued documents, section 4; A17–A21): only of an issued invoice, only differences
 * against its current state, issued from the shared series with the invoice's VAT payer flag.
 */
final class CorrectiveDocumentTest extends TestCase
{
    use BuildsIssuedInvoices;
    use BuildsParties;
    use RunsUseCases;

    private User $user;

    private Business $business;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->frontendUser();
        $businessFactory = Business::factory();
        $this->business = $businessFactory->create(
            [
                'user_id' => $this->user->id,
                'is_vat_payer' => true,
                'register_entry' => 'C 12345 vedená u Krajského soudu v Brně',
            ],
        );
    }

    #[Test]
    public function a_draft_invoice_cannot_be_corrected(): void
    {
        $documentFactory = IssuedDocument::factory();
        $draftFactory = $documentFactory->draft();
        $draft = $draftFactory->create(
            [
                'user_id' => $this->user->id,
                'business_id' => $this->business->id,
            ],
        );

        $this->expectException(InvoiceNotIssuedException::class);
        $this->create($draft, []);
    }

    #[Test]
    public function a_correction_refers_to_the_invoice_and_stores_only_the_differences(): void
    {
        $invoice = $this->invoice();
        [$consulting, $travel] = $this->lineIds($invoice);

        $document = $this->create(
            $invoice,
            [$consulting => '1', $travel => '0'],
        );

        $this->assertDatabaseHas(
            'corrective_documents',
            [
                'document_id' => $document->id->value,
                'invoice_id' => $invoice->id,
                'reason' => 'Vrácení zboží',
            ],
        );
        $this->assertDatabaseHas(
            'issued_documents',
            [
                'id' => $document->id->value,
                'type' => 'corrective_document',
                'payment_status' => null,
                'is_vat_payer' => true,
                // (100 + 50) * 1.21
                'total' => '-181.50',
                'number' => null,
            ],
        );
        $this->assertSame(
            [
                [$consulting, '-1.000'],
                [$travel, '-1.000'],
            ],
            $this->storedDifferences($document),
        );
    }

    #[Test]
    public function a_further_correction_starts_from_the_issued_corrections_and_ignores_drafts(): void
    {
        $invoice = $this->invoice();
        [$consulting, $travel] = $this->lineIds($invoice);
        $first = $this->create(
            $invoice,
            [$consulting => '1'],
            [$this->addedLine(
                'Doprava',
                '1',
                '30',
            )],
        );
        $this->issue($first, '20260002');
        // A draft correction does not change the current state
        $this->create($invoice, [$travel => '0']);

        $form = $this->runAs(
            $this->idOf($this->user),
            new GetCorrectiveDocumentCreateForm(
                $this->idOf($this->user),
                InvoiceId::fromInt($invoice->id),
            ),
        );

        $state = [];
        foreach ($form->state->lines() as $line) {
            $state[$line->line->name] = $line->quantity->decimal();
        }
        $this->assertSame(
            [
                'Konzultace' => '1.000',
                'Cestovné' => '1.000',
                'Doprava' => '1.000',
            ],
            $state,
        );
        // The invoice 302.50, minus one consultation 121.00, plus the transport 36.30
        $this->assertTrue(
            $form->state->total->equals(
                Money::fromString('217.80', Currency::CZK),
            ),
        );
    }

    #[Test]
    public function a_line_an_earlier_correction_added_can_be_corrected(): void
    {
        $invoice = $this->invoice();
        $first = $this->create(
            $invoice,
            [],
            [$this->addedLine(
                'Sleva',
                '-1',
                '20',
            )],
        );
        $this->issue($first, '20260002');
        $discount = $this->lineIds($first->id->value)[0];

        $second = $this->create($invoice, [$discount => '0']);

        $this->assertSame(
            [[$discount, '1.000']],
            $this->storedDifferences($second),
        );
        $this->expectException(CorrectionBelowZeroException::class);
        // A discount taken back further would turn into a charge
        $this->create($invoice, [$discount => '1']);
    }

    #[Test]
    public function no_quantity_of_the_current_state_falls_below_zero(): void
    {
        $invoice = $this->invoice();
        [$consulting] = $this->lineIds($invoice);

        $this->expectException(CorrectionBelowZeroException::class);
        $this->create($invoice, [$consulting => '-1']);
    }

    #[Test]
    public function two_drafts_cannot_both_take_the_same_quantity(): void
    {
        $invoice = $this->invoice();
        [, $travel] = $this->lineIds($invoice);
        $first = $this->create($invoice, [$travel => '0']);
        $second = $this->create($invoice, [$travel => '0']);
        $this->issue($first, '20260002');

        $this->expectException(CorrectionBelowZeroException::class);
        $this->issue($second, '20260003');
    }

    #[Test]
    public function issuing_numbers_from_the_shared_series_and_stores_the_vat_differences_and_the_pdf(): void
    {
        $invoice = $this->invoice();
        [$consulting] = $this->lineIds($invoice);
        $document = $this->create($invoice, [$consulting => '1']);

        try {
            $this->issue($document, '20260001');
            $this->fail('The number of the invoice was accepted');
        } catch (InvoiceNumberTakenException $e) {
            $this->assertSame('20260002', $e->suggestion?->value);
        }
        $this->issue(
            $document,
            '20260002',
            new DateTimeImmutable('2026-03-11'),
        );

        $issued = IssuedDocument::findOrFail($document->id->value);
        $this->assertSame('20260002', $issued->number);
        $this->assertSame(
            '2026-03-12',
            $issued->issue_date->format('Y-m-d'),
        );
        // The day of the correction is the tax point date
        $this->assertSame(
            '2026-03-11',
            $issued->tax_point_date->format('Y-m-d'),
        );
        $this->assertSame('C 12345 vedená u Krajského soudu v Brně', $issued->register_entry);
        $this->assertNotNull($issued->pdf_hash);
        $this->assertDatabaseHas(
            'vat_lines',
            [
                'document_id' => $issued->id,
                'rate' => '21.00',
                'base' => '-100.00',
                'vat' => '-21.00',
            ],
        );
    }

    #[Test]
    public function a_failure_to_record_the_pdf_leaves_a_draft_and_no_file(): void
    {
        $invoice = $this->invoice();
        [$consulting] = $this->lineIds($invoice);
        $document = $this->create($invoice, [$consulting => '1']);
        $this->app->instance(
            CorrectiveDocumentWriteRepositoryInterface::class,
            new PdfRefusingCorrectiveDocumentRepository(
                $this->app->make(CorrectiveDocumentWriteRepositoryInterface::class),
            ),
        );

        try {
            $this->issue($document, '20260002');
            $this->fail('Issuing succeeded without recording the PDF');
        } catch (RuntimeException $exception) {
            // Not a database failure, which is a RuntimeException too
            $this->assertStringContainsString('could not be recorded', $exception->getMessage());
        }

        $this->assertDatabaseHas(
            'issued_documents',
            [
                'id' => $document->id->value,
                'number' => null,
                'issued_at' => null,
                'pdf_path' => null,
            ],
        );
        // Only the invoice's own PDF is left
        $disk = Storage::disk('documents');
        $this->assertSame([$invoice->pdf_path], $disk->allFiles());
    }

    #[Test]
    public function an_empty_day_of_the_correction_is_the_issue_date(): void
    {
        $invoice = $this->invoice();
        [$consulting] = $this->lineIds($invoice);
        $document = $this->create($invoice, [$consulting => '1']);

        $this->issue($document, '20260002');

        $issued = IssuedDocument::findOrFail($document->id->value);
        $this->assertSame(
            '2026-03-12',
            $issued->tax_point_date->format('Y-m-d'),
        );
    }

    #[Test]
    public function a_non_payers_correction_stays_without_vat_after_the_business_became_a_payer(): void
    {
        $this->business->update(['is_vat_payer' => false]);
        $invoice = $this->invoiceOf([[
            'Konzultace',
            '2',
            '100',
            '0',
        ]]);
        $this->business->update(['is_vat_payer' => true]);
        [$consulting] = $this->lineIds($invoice);

        try {
            $this->create(
                $invoice,
                [],
                [$this->addedLine(
                    'Doprava',
                    '1',
                    '30',
                    '21',
                )],
            );
            $this->fail('A VAT rate was accepted on a non-payer\'s correction');
        } catch (NonPayerVatRateException) {
            // The VAT payer flag is the invoice's, not the business's
        }
        $document = $this->create($invoice, [$consulting => '1']);
        $this->issue($document, '20260002');

        $issued = IssuedDocument::findOrFail($document->id->value);
        $this->assertFalse($issued->is_vat_payer);
        $this->assertSame('-100.00', $issued->total);
        $this->assertDatabaseMissing('vat_lines', ['document_id' => $issued->id]);
    }

    #[Test]
    public function a_correction_takes_the_qr_payment_switch_over_from_the_invoice(): void
    {
        $this->business->update(['is_qr_payment' => false]);
        $invoice = $this->invoice();
        $this->business->update(['is_qr_payment' => true]);
        $document = $this->create(
            $invoice,
            [],
            [$this->addedLine(
                'Doprava',
                '1',
                '30',
                '21',
            )],
        );

        $this->issue($document, '20260002');

        $issued = IssuedDocument::findOrFail($document->id->value);
        $this->assertFalse($issued->is_qr_payment);
    }

    #[Test]
    public function a_correction_without_lines_corrects_the_parties_with_a_zero_difference(): void
    {
        $invoice = $this->invoice();
        $customer = DocumentPartyDTO::fromProfile(
            $this->profile(
                'Opravený odběratel s.r.o.',
                '27074358',
                address: $this->brnoAddress(),
            ),
        );

        $document = $this->create(
            $invoice,
            [],
            [],
            $customer,
        );
        $this->issue($document, '20260002');

        $issued = IssuedDocument::findOrFail($document->id->value);
        $this->assertSame('0.00', $issued->total);
        $this->assertSame('Opravený odběratel s.r.o.', $issued->customer_name);
        $this->assertSame('27074358', $issued->customer_company_number);
        $this->assertDatabaseMissing('issued_document_lines', ['document_id' => $issued->id]);
        // The invoice keeps its parties
        $invoice->refresh();
        $this->assertNotSame('Opravený odběratel s.r.o.', $invoice->customer_name);
    }

    #[Test]
    public function an_issued_correction_is_neither_changed_nor_deleted(): void
    {
        $invoice = $this->invoice();
        [$consulting] = $this->lineIds($invoice);
        $document = $this->create($invoice, [$consulting => '1']);
        $this->issue($document, '20260002');
        $owner = $this->idOf($this->user);

        try {
            $this->runAs(
                $owner,
                new UpdateCorrectiveDocument(
                    $owner,
                    $document->id,
                    'Jiný důvod',
                    $document->parties->customer,
                    false,
                    [],
                    [],
                    [],
                ),
            );
            $this->fail('An issued correction was changed');
        } catch (InvoiceIssuedException) {
            // Changes only by another corrective document
        }
        $this->expectException(InvoiceIssuedException::class);
        $this->runAs(
            $owner,
            new DeleteCorrectiveDocument($owner, $document->id),
        );
    }

    #[Test]
    public function a_draft_correction_is_deleted_for_good(): void
    {
        $invoice = $this->invoice();
        [$consulting] = $this->lineIds($invoice);
        $document = $this->create($invoice, [$consulting => '1']);
        $owner = $this->idOf($this->user);

        $this->runAs(
            $owner,
            new DeleteCorrectiveDocument($owner, $document->id),
        );

        $this->assertDatabaseMissing('issued_documents', ['id' => $document->id->value]);
        $this->assertDatabaseMissing('corrective_documents', ['document_id' => $document->id->value]);
        $this->assertDatabaseHas('issued_documents', ['id' => $invoice->id]);
    }

    private function invoice(): IssuedDocument
    {
        return $this->invoiceOf(
            [
                [
                    'Konzultace',
                    '2',
                    '100',
                    '21',
                ],
                [
                    'Cestovné',
                    '1',
                    '50',
                    '21',
                ],
            ],
        );
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: string}>  $lines
     */
    private function invoiceOf(array $lines): IssuedDocument
    {
        return $this->issuedInvoiceOf(
            $this->user,
            $this->business,
            $lines,
        );
    }

    /**
     * @param  array<int, string>  $quantities
     * @param  list<CorrectiveLineWriteData>  $addedLines
     */
    private function create(
        IssuedDocument $invoice,
        array $quantities,
        array $addedLines = [],
        ?DocumentPartyDTO $customer = null,
    ): CorrectiveDocumentDTO {
        $owner = $this->idOf($this->user);
        $customer ??= DocumentPartyDTO::fromProfile(
            $this->profile(
                (string) $invoice->customer_name,
                address: $this->brnoAddress(),
            ),
        );

        return $this->runAs(
            $owner,
            new CreateCorrectiveDocument(
                $owner,
                InvoiceId::fromInt($invoice->id),
                'Vrácení zboží',
                $customer,
                false,
                $this->basisOf($this->user, $invoice->id),
                $quantities,
                $addedLines,
            ),
        );
    }

    private function issue(
        CorrectiveDocumentDTO $document,
        string $number,
        ?DateTimeImmutable $correctionDate = null,
    ): void {
        $owner = $this->idOf($this->user);
        $this->runAs(
            $owner,
            new IssueCorrectiveDocument(
                $owner,
                CorrectiveDocumentId::fromInt($document->id->value),
                new InvoiceNumber($number),
                new DateTimeImmutable('2026-03-12'),
                $correctionDate,
            ),
        );
    }

    private function addedLine(
        string $name,
        string $quantity,
        string $price,
        string $rate = '21',
    ): CorrectiveLineWriteData {
        return new CorrectiveLineWriteData(
            name: $name,
            quantity: $quantity,
            unit: Unit::PIECES,
            price: Money::fromString($price, Currency::CZK),
            taxRate: $rate,
        );
    }

    /**
     * @return list<int> The line ids of a document in the order they were stored
     */
    private function lineIds(IssuedDocument|int $document): array
    {
        $documentId = $document instanceof IssuedDocument ? $document->id : $document;
        $lineQuery = IssuedDocumentLine::where('document_id', $documentId);
        $lineQuery->orderBy('id');

        $ids = $lineQuery->pluck('id');

        return $ids->all();
    }

    /**
     * @return list<array{0: int, 1: string}> The corrected line id and the signed quantity of each difference line
     */
    private function storedDifferences(CorrectiveDocumentDTO $document): array
    {
        $differences = [];
        foreach ($document->lines as $line) {
            $differences[] = [$line->correctedLineId?->value, $line->line->quantity];
        }

        return $differences;
    }
}
