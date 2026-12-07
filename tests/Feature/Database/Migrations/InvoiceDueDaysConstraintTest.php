<?php

declare(strict_types=1);

namespace Tests\Feature\Database\Migrations;

use App\Domain\Invoice\ValueObjects\InvoiceDueDate;
use App\Models\IssuedDocument;
use Illuminate\Database\QueryException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every stored invoice has due days InvoiceDueDate accepts, so its due date can always be computed.
 */
final class InvoiceDueDaysConstraintTest extends TestCase
{
    #[Test]
    public function due_days_within_the_range_are_stored(): void
    {
        $invoiceFactory = IssuedDocument::factory();
        $first = $invoiceFactory->create(['due_in' => 0]);
        $last = $invoiceFactory->create(['due_in' => InvoiceDueDate::MAX_DAYS]);

        $this->assertDatabaseHas('issued_documents', ['id' => $first->id, 'due_in' => 0]);
        $this->assertDatabaseHas('issued_documents', ['id' => $last->id, 'due_in' => InvoiceDueDate::MAX_DAYS]);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function dueDaysOutsideTheRange(): iterable
    {
        yield 'negative' => [-1];
        yield 'above the maximum' => [InvoiceDueDate::MAX_DAYS + 1];
    }

    #[Test]
    #[DataProvider('dueDaysOutsideTheRange')]
    public function due_days_outside_the_range_are_refused(int $dueDays): void
    {
        $invoiceFactory = IssuedDocument::factory();
        $invoice = $invoiceFactory->create();

        $this->expectException(QueryException::class);

        $invoice->forceFill(['due_in' => $dueDays]);
        $invoice->save();
    }
}
