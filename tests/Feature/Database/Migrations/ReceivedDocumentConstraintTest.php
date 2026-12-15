<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Migrations;

use App\Domain\ReceivedDocument\Enums\ReceivedDocumentType;
use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentCategory;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AssertsDatabaseRefusal;
use Tests\TestCase;

/**
 * The columns of each received document type, the duplicate key and the amounts are enforced by MySQL
 * (docs/design/DESIGN_RECEIVED_DOCUMENTS.md, section 1).
 */
final class ReceivedDocumentConstraintTest extends TestCase
{
    use AssertsDatabaseRefusal;

    private const CHECK_VIOLATION = 3819;

    private const DUPLICATE_KEY = 1062;

    /** @return array<string, array{ReceivedDocumentType, array<string, mixed>}> */
    public static function violations(): array
    {
        return [
            'other expense without its date' => [ReceivedDocumentType::OTHER_EXPENSE, ['expense_date' => null]],
            'other expense with a number' => [ReceivedDocumentType::OTHER_EXPENSE, ['number' => 'X-1']],
            'other expense with a DUZP' => [ReceivedDocumentType::OTHER_EXPENSE, ['tax_point_date' => '2026-01-01']],
            'other expense with a due date' => [ReceivedDocumentType::OTHER_EXPENSE, ['due_date' => '2026-01-01']],
            'other expense with a flag' => [ReceivedDocumentType::OTHER_EXPENSE, ['is_customer_vat_payer' => false]],
            'tax document without a number' => [ReceivedDocumentType::RECEIVED_INVOICE, ['number' => null]],
            'tax document without a DUZP' => [ReceivedDocumentType::RECEIVED_INVOICE, ['tax_point_date' => null]],
            'tax document without a flag' => [ReceivedDocumentType::RECEIPT, ['is_supplier_vat_payer' => null]],
            'tax document with an expense date' => [ReceivedDocumentType::RECEIPT, ['expense_date' => '2026-01-01']],
            'document with VAT without the date of receipt' => [
                ReceivedDocumentType::RECEIVED_INVOICE,
                ['received_date' => null],
            ],
            'document without VAT with a date of receipt' => [
                ReceivedDocumentType::RECEIVED_INVOICE,
                ['is_supplier_vat_payer' => false],
            ],
            'receipt with a due date' => [ReceivedDocumentType::RECEIPT, ['due_date' => '2026-01-20']],
            'negative total' => [ReceivedDocumentType::RECEIVED_INVOICE, ['total' => -1]],
        ];
    }

    /**
     * @param  array<string, mixed>  $change
     */
    #[Test]
    #[DataProvider('violations')]
    public function a_column_the_type_does_not_allow_is_refused(ReceivedDocumentType $type, array $change): void
    {
        $document = $this->document($type);

        $this->assertRefused(
            function () use ($document, $change): void {
                $documentQuery = DB::table('received_documents');
                $documentQuery->where('id', $document->id);
                $documentQuery->update($change);
            },
            self::CHECK_VIOLATION,
        );
    }

    #[Test]
    public function each_type_with_its_own_columns_is_accepted(): void
    {
        $invoice = $this->document(ReceivedDocumentType::RECEIVED_INVOICE);
        $receipt = $this->document(ReceivedDocumentType::RECEIPT);
        $expense = $this->document(ReceivedDocumentType::OTHER_EXPENSE);

        $this->assertModelExists($invoice);
        $this->assertModelExists($receipt);
        $this->assertModelExists($expense);
    }

    #[Test]
    public function a_supplier_document_number_is_unique_per_user_and_supplier_company_number(): void
    {
        $first = $this->document(
            ReceivedDocumentType::RECEIPT,
            ['supplier_company_number' => '12345678', 'number' => 'UC-1'],
        );
        // Another user, and a supplier without a company number, are not checked
        $this->document(
            ReceivedDocumentType::RECEIPT,
            ['supplier_company_number' => '12345678', 'number' => 'UC-1'],
        );
        $sameUser = [
            'user_id' => $first->user_id,
            'business_id' => $first->business_id,
            'number' => 'UC-1',
        ];
        $this->document(
            ReceivedDocumentType::RECEIPT,
            [...$sameUser, 'supplier_company_number' => null],
        );
        $this->document(
            ReceivedDocumentType::RECEIPT,
            [...$sameUser, 'supplier_company_number' => null],
        );

        $this->assertRefused(
            fn (): ReceivedDocument => $this->document(
                ReceivedDocumentType::RECEIPT,
                [...$sameUser, 'supplier_company_number' => '12345678'],
            ),
            self::DUPLICATE_KEY,
        );
    }

    #[Test]
    public function a_vat_summary_has_one_row_per_rate_and_no_negative_amount(): void
    {
        $document = $this->document(ReceivedDocumentType::RECEIVED_INVOICE);
        $vatLine = [
            'document_id' => $document->id,
            'rate' => 21,
            'base' => 100,
            'vat' => 21,
        ];
        $this->insert('received_vat_lines', $vatLine);

        $this->assertRefused(
            fn (): bool => $this->insert('received_vat_lines', $vatLine),
            self::DUPLICATE_KEY,
        );
        $this->assertRefused(
            fn (): bool => $this->insert(
                'received_vat_lines',
                [
                    ...$vatLine,
                    'rate' => 12,
                    'base' => -1,
                ],
            ),
            self::CHECK_VIOLATION,
        );
    }

    #[Test]
    public function a_line_has_no_negative_amount(): void
    {
        $document = $this->document(ReceivedDocumentType::OTHER_EXPENSE);
        $categoryFactory = ReceivedDocumentCategory::factory();
        $category = $categoryFactory->create(['user_id' => $document->user_id]);

        $this->assertRefused(
            fn (): bool => $this->insert(
                'received_document_lines',
                [
                    'document_id' => $document->id,
                    'description' => 'Office supplies',
                    'category_id' => $category->id,
                    'amount' => -1,
                ],
            ),
            self::CHECK_VIOLATION,
        );
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function insert(string $table, array $row): bool
    {
        $tableQuery = DB::table($table);

        return $tableQuery->insert($row);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function document(ReceivedDocumentType $type, array $attributes = []): ReceivedDocument
    {
        $receivedDocumentFactory = ReceivedDocument::factory();

        return $receivedDocumentFactory->create(
            [...$this->columnsOf($type), ...$attributes],
        );
    }

    /**
     * The columns that make a factory row (an other expense) a valid row of the type; a received invoice is
     * between two VAT payers, a receipt is not.
     *
     * @return array<string, mixed>
     */
    private function columnsOf(ReceivedDocumentType $type): array
    {
        if ($type === ReceivedDocumentType::OTHER_EXPENSE) {
            return [];
        }
        $payers = $type === ReceivedDocumentType::RECEIVED_INVOICE;

        return [
            'type' => $type->value,
            'number' => 'D-' . uniqid(),
            'issue_date' => '2026-01-03',
            'tax_point_date' => '2026-01-01',
            'expense_date' => null,
            'received_date' => $payers ? '2026-01-05' : null,
            'due_date' => $payers ? '2026-01-17' : null,
            'is_customer_vat_payer' => $payers,
            'is_supplier_vat_payer' => $payers,
        ];
    }
}
