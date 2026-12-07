<?php

declare(strict_types=1);

namespace Tests\Feature\Console\Commands;

use App\Domain\Invoice\Enums\InvoiceStatus;
use App\Domain\Invoice\Notifications\Contracts\InvoiceReminderNotifierInterface;
use App\Domain\Invoice\Notifications\DTO\InvoiceReminderDTO;
use App\Domain\Invoice\Notifications\Enums\InvoiceReminderType;
use App\Domain\Shared\Notifications\DTO\Recipient;
use App\Models\Business;
use App\Models\IssuedDocument;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\BuildsIssuedInvoices;
use Tests\Support\BuildsParties;
use Tests\Support\Fakes\CapturingInvoiceReminderNotifier;
use Tests\Support\RunsUseCases;
use Tests\TestCase;

final class CheckInvoicePaymentStatusFeatureTest extends TestCase
{
    use BuildsIssuedInvoices;
    use BuildsParties;
    use RunsUseCases;

    /** @return array<string, array{int, InvoiceReminderType}> */
    public static function dueDates(): array
    {
        return [
            'upcoming' => [3, InvoiceReminderType::UPCOMING_DUE],
            'today' => [0, InvoiceReminderType::DUE_TODAY],
            'overdue' => [-1, InvoiceReminderType::OVERDUE],
        ];
    }

    #[Test]
    #[DataProvider('dueDates')]
    public function sends_both_roles_from_the_snapshot_without_a_contact(int $days, InvoiceReminderType $type): void
    {
        $now = CarbonImmutable::now();
        $date = $now->setDate(
            2026,
            10,
            29,
        );
        $this->travelTo(
            $date->setTime(17, 45),
        );
        $notifier = $this->captureReminders();
        $invoiceFactory = IssuedDocument::factory();
        $now = CarbonImmutable::now();
        $date = $now->startOfDay();
        $date = $date->subDays(10);
        $invoiceFactory->create(
            [
                'number' => '20260001',
                'issue_date' => $date->addDays($days),
                'due_in' => 10,
                'payment_status' => InvoiceStatus::PENDING->value,
                'contact_id' => null,
                'supplier_name' => 'Saved supplier',
                'supplier_email' => 'saved-supplier@example.test',
                'supplier_country' => 'DE',
                'customer_name' => 'Saved customer',
                'customer_email' => 'saved-customer@example.test',
                'customer_country' => 'SK',
            ],
        );

        $this->assertSame(
            0,
            Artisan::call('invoices:check-payment-status'),
        );
        $this->assertCount(2, $notifier->sent);
        foreach ($notifier->sent as [$sentType, $payload, $recipient]) {
            $this->assertSame($type, $sentType);
            $this->assertSame('20260001', $payload->invoiceNumber);
            $date = $now->addDays($days);
            $this->assertSame(
                $date->toDateString(),
                $payload->dueDate->format('Y-m-d'),
            );
            $supplier = $payload->recipientType === 'supplier';
            $this->assertSame($supplier ? 'Saved supplier' : 'Saved customer', $recipient->name);
            $this->assertSame(
                $supplier ? 'saved-supplier@example.test' : 'saved-customer@example.test',
                $recipient->email,
            );
            $this->assertSame($supplier ? 'de' : 'sk', $payload->locale);
            $this->assertSame($type === InvoiceReminderType::UPCOMING_DUE ? $days : null, $payload->daysLeft);
            $this->assertSame($type === InvoiceReminderType::OVERDUE ? -$days : null, $payload->daysOverdue);
        }
    }

    #[Test]
    public function skips_empty_snapshot_emails_even_when_the_business_has_an_email(): void
    {
        $notifier = $this->captureReminders();
        $invoice = $this->dueInvoice(['supplier_email' => null, 'customer_email' => null]);
        $businessQuery = Business::whereKey($invoice->business_id);
        $businessQuery->update(['email' => 'live-business@example.test']);

        $this->assertSame(
            0,
            Artisan::call('invoices:check-payment-status'),
        );
        $this->assertSame([], $notifier->sent);
        $this->assertStringContainsString('Notifications sent: 0 upcoming, 0 today, 0 overdue.', Artisan::output());
    }

    #[Test]
    public function counts_days_from_todays_date_in_prague(): void
    {
        // 23:30 UTC on 28 October is already 29 October in Prague
        $this->travelTo(
            CarbonImmutable::parse('2026-10-28 23:30', 'UTC'),
        );
        $notifier = $this->captureReminders();
        $invoiceFactory = IssuedDocument::factory();
        $invoiceFactory->create(
            [
                'issue_date' => '2026-10-19',
                'due_in' => 10,
                'payment_status' => InvoiceStatus::PENDING->value,
                'supplier_email' => null,
                'customer_email' => 'customer@example.test',
            ],
        );

        $this->assertSame(
            0,
            Artisan::call('invoices:check-payment-status'),
        );
        $this->assertCount(1, $notifier->sent);
        $this->assertSame(InvoiceReminderType::DUE_TODAY, $notifier->sent[0][0]);
    }

    #[Test]
    public function counts_only_sent_notifications_and_keeps_the_payment_status(): void
    {
        $notifier = $this->captureReminders();
        $invoice = $this->dueInvoice(
            ['supplier_email' => null, 'customer_email' => 'one-off@example.test'],
        );
        $status = $invoice->payment_status;

        $this->assertSame(
            0,
            Artisan::call('invoices:check-payment-status'),
        );
        $this->assertCount(1, $notifier->sent);
        $this->assertStringContainsString('0 upcoming, 1 today, 0 overdue', Artisan::output());
        $this->assertSame($status, $invoice->fresh()->payment_status);
    }

    #[Test]
    public function skips_paid_zero_drafts_and_other_due_dates(): void
    {
        $notifier = $this->captureReminders();
        $this->dueInvoice(
            ['payment_status' => InvoiceStatus::PAID->value],
        );
        $this->dueInvoice(['total' => 0]);
        // A draft has no issue date, so it has no due date to remind of
        $this->dueInvoice(
            [
                'number' => null,
                'issue_date' => null,
                'tax_point_date' => null,
                'issued_at' => null,
                'issued_by' => null,
                'is_vat_payer' => null,
            ],
        );
        $this->dueInvoice(['due_in' => 12]);
        $this->assertSame(
            0,
            Artisan::call('invoices:check-payment-status'),
        );
        $this->assertSame([], $notifier->sent);
    }

    #[Test]
    public function uses_custom_offsets(): void
    {
        $notifier = $this->captureReminders();
        $this->dueInvoice(['due_in' => 15, 'supplier_email' => null]);
        $this->dueInvoice(['due_in' => 8, 'supplier_email' => null]);
        $this->assertSame(
            0,
            Artisan::call('invoices:check-payment-status', ['--days-before' => 5, '--days-after' => 2]),
        );
        $this->assertCount(2, $notifier->sent);
        $this->assertStringContainsString('1 upcoming, 0 today, 1 overdue', Artisan::output());
    }

    #[Test]
    public function rejects_invalid_offsets_without_sending(): void
    {
        $notifier = $this->captureReminders();
        $this->dueInvoice();
        foreach (
            [
                '0',
                '-1',
                '1.5',
                'three',
            ] as $offset
        ) {
            $this->assertSame(
                2,
                Artisan::call('invoices:check-payment-status', ['--days-before' => $offset]),
            );
        }
        $this->assertSame([], $notifier->sent);
    }

    #[Test]
    public function fails_when_a_reminder_cannot_be_queued(): void
    {
        $this->app->instance(
            InvoiceReminderNotifierInterface::class,
            new class implements InvoiceReminderNotifierInterface
            {
                public function send(
                    InvoiceReminderType $type,
                    InvoiceReminderDTO $payload,
                    Recipient $recipient,
                ): void {
                    throw new RuntimeException('The mail queue is unavailable');
                }
            },
        );
        $this->dueInvoice();
        $this->assertSame(
            1,
            Artisan::call('invoices:check-payment-status'),
        );
    }

    #[Test]
    public function queues_each_reminder_outside_a_transaction_a_later_failure_would_roll_back(): void
    {
        $notifier = new class implements InvoiceReminderNotifierInterface
        {
            /** @var list<int> */
            public array $transactionLevels = [];

            public function send(
                InvoiceReminderType $type,
                InvoiceReminderDTO $payload,
                Recipient $recipient,
            ): void {
                $this->transactionLevels[] = DB::transactionLevel();
                if (count($this->transactionLevels) === 2) {
                    throw new RuntimeException('The mail queue is unavailable');
                }
            }
        };
        $this->app->instance(InvoiceReminderNotifierInterface::class, $notifier);
        $this->dueInvoice(['customer_email' => null]);
        $this->dueInvoice(['customer_email' => null]);
        $levelBefore = DB::transactionLevel();

        $this->assertSame(
            1,
            Artisan::call('invoices:check-payment-status'),
        );
        $this->assertSame(
            [$levelBefore, $levelBefore],
            $notifier->transactionLevels,
        );
    }

    /** @param array<string, mixed> $overrides */
    private function dueInvoice(array $overrides = []): IssuedDocument
    {
        $invoiceFactory = IssuedDocument::factory();

        $now = CarbonImmutable::now();

        return $invoiceFactory->create(
            $overrides + [
                'issue_date' => $now->subDays(10),
                'due_in' => 10,
                'payment_status' => InvoiceStatus::PENDING->value,
                'supplier_email' => 'supplier@example.test',
                'customer_email' => 'customer@example.test',
            ],
        );
    }

    #[Test]
    public function reminds_of_the_amount_owed_after_the_corrections_and_skips_a_fully_corrected_invoice(): void
    {
        $user = $this->frontendUser();
        $businessFactory = Business::factory();
        $business = $businessFactory->create(
            [
                'user_id' => $user->id,
                'is_vat_payer' => true,
            ],
        );
        $corrected = $this->issuedInvoiceOf(
            $user,
            $business,
            [[
                'Stůl',
                '1',
                '100.00',
                '21',
            ]],
            '20260001',
        );
        $partly = $this->issuedInvoiceOf(
            $user,
            $business,
            [[
                'Stůl',
                '1',
                '100.00',
                '21',
            ], [
                'Židle',
                '1',
                '50.00',
                '21',
            ]],
            '20260002',
        );
        // Each correction cancels the first line: 121 CZK of the invoices
        $this->issueCorrection(
            $user,
            $this->correctionDraftOf($user, $corrected),
            '20260003',
        );
        $this->issueCorrection(
            $user,
            $this->correctionDraftOf($user, $partly),
            '20260004',
        );
        $invoiceQuery = IssuedDocument::whereKey([$corrected->id, $partly->id]);
        $invoiceQuery->update(
            ['supplier_email' => null, 'customer_email' => 'customer@example.test'],
        );
        // Issued on 10 March with 14 days to pay
        $this->travelTo(
            CarbonImmutable::parse('2026-03-24 12:00'),
        );
        $notifier = $this->captureReminders();

        $this->assertSame(
            0,
            Artisan::call('invoices:check-payment-status'),
        );
        $this->assertCount(1, $notifier->sent);
        [$type, $payload] = $notifier->sent[0];
        $this->assertSame(InvoiceReminderType::DUE_TODAY, $type);
        $this->assertSame('20260002', $payload->invoiceNumber);
        $this->assertSame('60.5', $payload->amountOwed->amount);
    }

    private function captureReminders(): CapturingInvoiceReminderNotifier
    {
        $notifier = new CapturingInvoiceReminderNotifier;
        $this->app->instance(InvoiceReminderNotifierInterface::class, $notifier);

        return $notifier;
    }
}
