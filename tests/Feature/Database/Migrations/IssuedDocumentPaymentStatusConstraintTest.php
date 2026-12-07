<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Migrations;

use App\Models\IssuedDocument;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Only an invoice carries the payment status of its business case (D-050, point 18).
 */
final class IssuedDocumentPaymentStatusConstraintTest extends TestCase
{
    #[Test]
    public function an_invoice_without_a_payment_status_is_refused(): void
    {
        $invoiceFactory = IssuedDocument::factory();
        $invoice = $invoiceFactory->create();

        $this->expectException(QueryException::class);

        $this->updateRow($invoice->id, ['payment_status' => null]);
    }

    #[Test]
    public function another_document_type_is_stored_only_without_a_payment_status(): void
    {
        $invoiceFactory = IssuedDocument::factory();
        $document = $invoiceFactory->create();

        // No other type exists yet, so the row gets one the enum does not know
        $this->updateRow(
            $document->id,
            [
                'type' => 'other',
                'payment_status' => null,
            ],
        );
        $this->assertDatabaseHas(
            'issued_documents',
            [
                'id' => $document->id,
                'payment_status' => null,
            ],
        );

        $this->expectException(QueryException::class);

        $this->updateRow($document->id, ['payment_status' => 'pending']);
    }

    /** @param  array<string, string|null>  $values */
    private function updateRow(int $id, array $values): void
    {
        $query = DB::table('issued_documents');
        $query->where('id', $id);
        $query->update($values);
    }
}
