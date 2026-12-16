<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Persistence\Eloquent\Analytics\Repositories;

use App\Application\Analytics\Queries\GetCustomerRevenue;
use App\Application\Analytics\Queries\GetDashboard;
use App\Application\Analytics\Queries\GetInvoiceStatus;
use App\Application\Analytics\Queries\GetMonthlyRevenue;
use App\Application\Analytics\Queries\GetPaymentMethods;
use App\Application\Analytics\Queries\GetRevenueExpenses;
use App\Application\Shared\UseCase\Contracts\QueryInterface;
use App\Domain\Analytics\DTO\StatisticsFilter;
use App\Domain\Analytics\Enums\StatisticsPeriod;
use App\Domain\Invoice\Enums\DocumentType;
use App\Domain\Party\ValueObjects\ContactId;
use App\Domain\ReceivedDocument\Enums\ReceivedDocumentType;
use App\Domain\Shared\Time\Contracts\ClockInterface;
use App\Domain\User\ValueObjects\UserId;
use App\Models\Contact;
use App\Models\IssuedDocument;
use App\Models\PaymentMethod;
use App\Models\ReceivedDocument;
use App\Models\ReceivedVatLine;
use App\Models\User;
use App\Models\VatLine;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Fakes\Shared\FixedClock;
use Tests\Support\RunsUseCases;
use Tests\TestCase;

final class EloquentApiStatisticsRepositoryTest extends TestCase
{
    use RunsUseCases;

    private UserId $owner;

    private Contact $client;

    private Contact $otherClient;

    protected function setUp(): void
    {
        parent::setUp();

        // The pending invoice below is due on this day
        $this->today('2026-02-03');
        $userFactory = User::factory();
        $user = $userFactory->create();
        $user->assignRole('frontend_user');
        $this->owner = UserId::fromInt($user->id);
        $contactFactory = Contact::factory();
        $this->client = $contactFactory->create(['user_id' => $user->id, 'name' => 'Alfa']);
        $this->otherClient = $contactFactory->create(['user_id' => $user->id, 'name' => 'Beta']);

        $this->invoice(
            $this->client,
            '2026-01-10',
            1000,
            'paid',
        );
        $this->invoice(
            $this->client,
            '2026-01-20',
            500,
            'pending',
        );
        $this->invoice(
            $this->otherClient,
            '2026-02-05',
            300,
            'paid',
        );
        // Outside the range and another user's invoice in the range
        $this->invoice(
            $this->client,
            '2025-12-31',
            7000,
            'paid',
        );
        $this->invoice(
            $contactFactory->create(),
            '2026-01-15',
            9000,
            'paid',
        );
    }

    #[Test]
    public function monthly_revenue_sums_the_users_invoices_in_the_range_by_month(): void
    {
        $rows = $this->statistics(
            new GetMonthlyRevenue(
                $this->owner,
                $this->filter(
                    new DateTimeImmutable('2026-01-01'),
                    new DateTimeImmutable('2026-02-28'),
                    [],
                ),
            ),
        );

        $this->assertSame(
            [
                [
                    'month' => '2026-01',
                    'total' => 1500.0,
                    'paid' => 1000.0,
                ],
                [
                    'month' => '2026-02',
                    'total' => 300.0,
                    'paid' => 300.0,
                ],
            ],
            $this->numeric($rows, ['total', 'paid']),
        );
    }

    #[Test]
    public function monthly_revenue_sums_the_tax_base_of_issued_invoices_by_the_month_of_their_tax_point(): void
    {
        $invoiceFactory = IssuedDocument::factory();
        $payerInvoice = $invoiceFactory->create(
            [
                'user_id' => $this->owner->value,
                'contact_id' => $this->client->id,
                'issue_date' => '2026-02-02',
                'tax_point_date' => '2026-01-31',
                'is_vat_payer' => true,
                'total' => 1210,
                'payment_status' => 'paid',
            ],
        );
        $vatLineQuery = VatLine::query();
        $vatLineQuery->create(
            [
                'document_id' => $payerInvoice->id,
                'rate' => 21,
                'base' => 1000,
                'vat' => 210,
            ],
        );
        // Issued in the range, but its tax point is before it
        $invoiceFactory->create(
            [
                'user_id' => $this->owner->value,
                'contact_id' => $this->client->id,
                'issue_date' => '2026-01-05',
                'tax_point_date' => '2025-12-30',
                'total' => 800,
            ],
        );
        // A draft is no revenue, whatever date it carries
        $draftFactory = $invoiceFactory->draft();
        $draftFactory->create(
            [
                'user_id' => $this->owner->value,
                'contact_id' => $this->client->id,
                'tax_point_date' => '2026-01-12',
                'total' => 4000,
            ],
        );

        $rows = $this->statistics(
            new GetMonthlyRevenue(
                $this->owner,
                $this->filter(
                    new DateTimeImmutable('2026-01-01'),
                    new DateTimeImmutable('2026-02-28'),
                    [],
                ),
            ),
        );

        $this->assertSame(
            [
                [
                    'month' => '2026-01',
                    'total' => 2500.0,
                    'paid' => 2000.0,
                ],
                [
                    'month' => '2026-02',
                    'total' => 300.0,
                    'paid' => 300.0,
                ],
            ],
            $this->numeric($rows, ['total', 'paid']),
        );
    }

    #[Test]
    public function client_filter_limits_every_invoice_query(): void
    {
        $rows = $this->statistics(
            new GetRevenueExpenses(
                $this->owner,
                $this->filter(
                    new DateTimeImmutable('2026-01-01'),
                    null,
                    [ContactId::fromInt($this->otherClient->id)],
                ),
            ),
        );

        $this->assertSame(
            [
                [
                    'month' => '2026-02',
                    'amount' => 300.0,
                    'type' => 'revenue',
                ],
            ],
            $this->numeric($rows, ['amount']),
        );
    }

    #[Test]
    public function customer_revenue_ranks_customers_by_total(): void
    {
        $rows = $this->statistics(
            new GetCustomerRevenue(
                $this->owner,
                $this->filter(
                    new DateTimeImmutable('2026-01-01'),
                    null,
                    [],
                ),
            ),
        );

        $this->assertSame(
            [
                [
                    'contact_id' => $this->client->id,
                    'customer_name' => 'Alfa',
                    'total' => 1500.0,
                ],
                [
                    'contact_id' => $this->otherClient->id,
                    'customer_name' => 'Beta',
                    'total' => 300.0,
                ],
            ],
            $this->numeric($rows, ['total']),
        );
    }

    #[Test]
    public function invoice_status_counts_invoices_per_status(): void
    {
        $rows = $this->statistics(
            new GetInvoiceStatus(
                $this->owner,
                $this->filter(
                    new DateTimeImmutable('2026-01-01'),
                    null,
                    [],
                ),
            ),
        );

        $counts = array_column(
            $rows,
            'count',
            'status',
        );
        ksort($counts);

        $this->assertSame(
            ['paid' => 2, 'pending' => 1],
            array_map('intval', $counts),
        );
    }

    #[Test]
    public function invoice_status_counts_unpaid_invoices_past_their_due_date_as_overdue(): void
    {
        $this->today('2026-02-04');
        // A zero invoice asks for no payment, so it is never overdue
        $this->invoice(
            $this->client,
            '2026-01-20',
            0,
            'pending',
        );
        $rows = $this->statistics(
            new GetInvoiceStatus(
                $this->owner,
                $this->filter(
                    new DateTimeImmutable('2026-01-01'),
                    null,
                    [],
                ),
            ),
        );

        $counts = array_column(
            $rows,
            'count',
            'status',
        );
        ksort($counts);

        $this->assertSame(
            [
                'overdue' => 1,
                'paid' => 2,
                'pending' => 1,
            ],
            array_map('intval', $counts),
        );
    }

    #[Test]
    public function invoice_status_counts_a_fully_corrected_invoice_apart(): void
    {
        $this->today('2026-02-04');
        $invoice = $this->invoice(
            $this->client,
            '2026-01-20',
            400,
            'pending',
        );
        // Credited to zero, the invoice owes nothing: it is neither overdue nor pending
        $this->correction(
            $invoice,
            '2026-01-25',
            -400,
        );
        $rows = $this->statistics(
            new GetInvoiceStatus(
                $this->owner,
                $this->filter(
                    new DateTimeImmutable('2026-01-01'),
                    null,
                    [],
                ),
            ),
        );

        $counts = array_column(
            $rows,
            'count',
            'status',
        );
        ksort($counts);

        $this->assertSame(
            [
                'fully_corrected' => 1,
                'overdue' => 1,
                'paid' => 2,
            ],
            array_map('intval', $counts),
        );
    }

    #[Test]
    public function a_correction_is_paid_revenue_when_its_invoice_is_paid(): void
    {
        $paid = $this->invoice(
            $this->client,
            '2026-01-12',
            600,
            'paid',
        );
        $this->correction(
            $paid,
            '2026-02-10',
            -200,
        );
        $rows = $this->statistics(
            new GetMonthlyRevenue(
                $this->owner,
                $this->filter(
                    new DateTimeImmutable('2026-01-01'),
                    new DateTimeImmutable('2026-02-28'),
                    [],
                ),
            ),
        );

        $this->assertSame(
            [
                [
                    'month' => '2026-01',
                    'total' => 2100.0,
                    'paid' => 1600.0,
                ],
                [
                    'month' => '2026-02',
                    'total' => 100.0,
                    'paid' => 100.0,
                ],
            ],
            $this->numeric($rows, ['total', 'paid']),
        );
    }

    #[Test]
    public function payment_methods_sum_invoices_per_method(): void
    {
        $rows = $this->statistics(
            new GetPaymentMethods(
                $this->owner,
                $this->filter(
                    new DateTimeImmutable('2026-01-01'),
                    null,
                    [],
                ),
            ),
        );

        $this->assertCount(1, $rows);
        $this->assertSame('bankaccount', $rows[0]['method']);
        $this->assertSame(1800.0, (float) $rows[0]['total']);
        $this->assertSame(3, (int) $rows[0]['count']);
    }

    #[Test]
    public function another_document_type_counts_in_revenue_but_not_as_an_invoice(): void
    {
        $this->invoice(
            $this->client,
            '2026-01-25',
            -200,
            'paid',
        );
        $documentQuery = IssuedDocument::query();
        $document = $documentQuery->latest('id');
        $documentId = $document->value('id');
        // No other type exists yet, so the row gets one the enum does not know
        $rowQuery = DB::table('issued_documents');
        $rowQuery->where('id', $documentId);
        $rowQuery->update(['type' => 'other', 'payment_status' => null]);
        $filter = $this->filter(
            new DateTimeImmutable('2026-01-01'),
            null,
            [],
        );

        $statuses = $this->statistics(
            new GetInvoiceStatus($this->owner, $filter),
        );
        $methods = $this->statistics(
            new GetPaymentMethods($this->owner, $filter),
        );
        $months = $this->statistics(
            new GetMonthlyRevenue($this->owner, $filter),
        );
        $dashboard = $this->runAs(
            $this->owner,
            new GetDashboard($this->owner),
        );

        $this->assertSame(
            3,
            array_sum(
                array_column($statuses, 'count'),
            ),
        );
        $this->assertSame(3, (int) $methods[0]['count']);
        $this->assertSame(1300.0, (float) $months[0]['total']);
        $statistics = $dashboard->statistics;
        $this->assertSame(4, $statistics->invoiceCount);
        $this->assertSame('8600', $statistics->totalAmount->amount);
    }

    #[Test]
    public function expenses_sum_the_base_of_the_users_received_documents_in_the_range_by_month(): void
    {
        $receivedDocumentFactory = ReceivedDocument::factory();
        foreach (
            [
                ['2026-01-03', 120],
                ['2026-01-28', 80],
                ['2026-03-01', 50],
            ] as [$date, $total]
        ) {
            $receivedDocumentFactory->create(
                [
                    'user_id' => $this->owner->value,
                    'expense_date' => $date,
                    'total' => $total,
                ],
            );
        }
        // A tax document belongs to the month of its DUZP
        $receivedDocumentFactory->create(
            [
                'user_id' => $this->owner->value,
                'type' => ReceivedDocumentType::RECEIVED_INVOICE->value,
                'number' => 'FV-' . uniqid(),
                'issue_date' => '2026-01-20',
                'tax_point_date' => '2026-01-20',
                'expense_date' => null,
                'is_customer_vat_payer' => false,
                'is_supplier_vat_payer' => false,
                'total' => 30,
            ],
        );
        // A document with VAT counts its base, not its total with the VAT
        $documentWithVat = $receivedDocumentFactory->create(
            [
                'user_id' => $this->owner->value,
                'type' => ReceivedDocumentType::RECEIVED_INVOICE->value,
                'number' => 'FV-' . uniqid(),
                'issue_date' => '2026-01-25',
                'tax_point_date' => '2026-01-25',
                'received_date' => '2026-01-26',
                'expense_date' => null,
                'is_customer_vat_payer' => true,
                'is_supplier_vat_payer' => true,
                'total' => 177,
            ],
        );
        $vatLineQuery = ReceivedVatLine::query();
        foreach (
            [
                [
                    '21.00',
                    100,
                    21,
                ],
                [
                    '12.00',
                    50,
                    6,
                ],
            ] as [$rate, $base, $vat]
        ) {
            $vatLineQuery->create(
                [
                    'document_id' => $documentWithVat->id,
                    'rate' => $rate,
                    'base' => $base,
                    'vat' => $vat,
                ],
            );
        }
        $receivedDocumentFactory->create(['expense_date' => '2026-01-10', 'total' => 999]);

        $rows = $this->statistics(
            new GetRevenueExpenses(
                $this->owner,
                $this->filter(
                    new DateTimeImmutable('2026-01-01'),
                    new DateTimeImmutable('2026-02-28'),
                    [],
                ),
            ),
        );

        $this->assertSame(
            [
                [
                    'month' => '2026-01',
                    'amount' => 380.0,
                    'type' => 'expense',
                ],
            ],
            $this->numeric(
                array_values(
                    array_filter(
                        $rows,
                        static fn (array $row): bool => $row['type'] === 'expense',
                    ),
                ),
                ['amount'],
            ),
        );
    }

    private function today(string $date): void
    {
        $application = app();
        $application->instance(
            ClockInterface::class,
            new FixedClock(
                new DateTimeImmutable($date),
            ),
        );
    }

    /**
     * @param  QueryInterface<list<array<string, mixed>>>  $query
     * @return list<array<string, mixed>>
     */
    private function statistics(QueryInterface $query): array
    {
        return $this->runAs($this->owner, $query);
    }

    /** @param  list<ContactId>  $contactIds */
    private function filter(
        DateTimeImmutable $from,
        ?DateTimeImmutable $to,
        array $contactIds,
    ): StatisticsFilter {
        return new StatisticsFilter(
            StatisticsPeriod::YEAR,
            $from,
            $to,
            $contactIds,
        );
    }

    /** The invoice is issued and taxed on the same day */
    private function invoice(
        Contact $client,
        string $date,
        int $amount,
        string $status,
    ): IssuedDocument {
        $invoiceFactory = IssuedDocument::factory();
        $paymentMethodQuery = PaymentMethod::where('slug', 'bankaccount');

        return $invoiceFactory->create(
            [
                'user_id' => $client->user_id,
                'contact_id' => $client->id,
                'issue_date' => $date,
                'tax_point_date' => $date,
                'due_in' => 14,
                'total' => $amount,
                'payment_status' => $status,
                'payment_method_id' => $paymentMethodQuery->value('id'),
            ],
        );
    }

    /** An issued corrective document of the invoice with its day of correction as the tax point date */
    private function correction(
        IssuedDocument $invoice,
        string $date,
        int $amount,
    ): void {
        $documentFactory = IssuedDocument::factory();
        $document = $documentFactory->create(
            [
                'type' => DocumentType::CORRECTIVE_DOCUMENT->value,
                'user_id' => $invoice->user_id,
                'contact_id' => $invoice->contact_id,
                'issue_date' => $date,
                'tax_point_date' => $date,
                'total' => $amount,
                'payment_status' => null,
            ],
        );
        $correctionQuery = DB::table('corrective_documents');
        $correctionQuery->insert(
            [
                'document_id' => $document->id,
                'invoice_id' => $invoice->id,
                'reason' => 'Dobropis',
            ],
        );
    }

    /**
     * MySQL returns sums as decimal strings; compare them as numbers.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $columns
     * @return list<array<string, mixed>>
     */
    private function numeric(array $rows, array $columns): array
    {
        return array_map(
            static function (array $row) use ($columns): array {
                foreach ($columns as $column) {
                    $row[$column] = (float) $row[$column];
                }

                return $row;
            },
            $rows,
        );
    }
}
