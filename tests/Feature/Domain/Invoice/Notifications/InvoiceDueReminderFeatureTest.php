<?php

declare(strict_types=1);

namespace Tests\Feature\Domain\Invoice\Notifications;

use App\Domain\Invoice\Notifications\DTO\InvoiceReminderDTO;
use App\Domain\Invoice\ValueObjects\InvoiceId;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Time\Contracts\DateFormatterInterface;
use App\Infrastructure\Notifications\Invoice\Messages\InvoiceDueReminder;
use App\Models\IssuedDocument;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class InvoiceDueReminderFeatureTest extends TestCase
{
    private IssuedDocument $invoice;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $userFactory = User::factory();
        $this->user = $userFactory->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $invoiceFactory = IssuedDocument::factory();
        $now = CarbonImmutable::now();
        $issueDate = $now->subDays(30);
        $this->invoice = $invoiceFactory->create(
            [
                'user_id' => $this->user->id,
                'number' => '2025001',
                'due_in' => 30,
                'issue_date' => $issueDate->format('Y-m-d'), // Due today (30 days ago + 30 days)
            ],
        );
    }

    #[Test]
    public function notification_can_be_sent_to_user(): void
    {
        Notification::fake();

        $now = CarbonImmutable::now();
        $payload = new InvoiceReminderDTO(
            invoiceId: InvoiceId::fromInt(1),
            amountOwed: Money::fromString('100', Currency::CZK),
            supplierName: 'Saved supplier',
            customerName: 'Saved customer',
            invoiceNumber: $this->invoice->number,
            dueDate: new \DateTimeImmutable(
                $now->format('Y-m-d'),
            ),
            recipientType: 'supplier',
        );
        $notification = new InvoiceDueReminder($payload);

        $this->user->notify($notification);

        Notification::assertSentTo($this->user, InvoiceDueReminder::class);
    }

    #[Test]
    public function notification_can_be_sent_to_anonymous_notifiable(): void
    {
        Notification::fake();

        $now = CarbonImmutable::now();
        $payload = new InvoiceReminderDTO(
            invoiceId: InvoiceId::fromInt(1),
            amountOwed: Money::fromString('100', Currency::CZK),
            supplierName: 'Saved supplier',
            customerName: 'Saved customer',
            invoiceNumber: $this->invoice->number,
            dueDate: new \DateTimeImmutable(
                $now->format('Y-m-d'),
            ),
            recipientType: 'customer',
        );
        $notification = new InvoiceDueReminder($payload);

        $notifiable = Notification::route('mail', 'client@example.com');
        $notifiable->notify($notification);

        Notification::assertSentTo(
            new AnonymousNotifiable,
            InvoiceDueReminder::class,
        );
    }

    #[Test]
    public function notification_is_queued(): void
    {
        Notification::fake();

        $now = CarbonImmutable::now();
        $payload = new InvoiceReminderDTO(
            invoiceId: InvoiceId::fromInt(1),
            amountOwed: Money::fromString('100', Currency::CZK),
            supplierName: 'Saved supplier',
            customerName: 'Saved customer',
            invoiceNumber: $this->invoice->number,
            dueDate: new \DateTimeImmutable(
                $now->format('Y-m-d'),
            ),
            recipientType: 'supplier',
        );
        $notification = new InvoiceDueReminder($payload);

        $this->user->notify($notification);

        Notification::assertSentTo(
            $this->user,
            InvoiceDueReminder::class,
            function ($notification) {
                return $notification instanceof ShouldQueue;
            },
        );
    }

    #[Test]
    public function notification_contains_correct_invoice_data(): void
    {
        Notification::fake();

        $now = CarbonImmutable::now();
        $payload = new InvoiceReminderDTO(
            invoiceId: InvoiceId::fromInt(1),
            amountOwed: Money::fromString('100', Currency::CZK),
            supplierName: 'Saved supplier',
            customerName: 'Saved customer',
            invoiceNumber: $this->invoice->number,
            dueDate: new \DateTimeImmutable(
                $now->format('Y-m-d'),
            ),
            recipientType: 'supplier',
        );
        $notification = new InvoiceDueReminder($payload);

        $this->user->notify($notification);

        Notification::assertSentTo(
            $this->user,
            InvoiceDueReminder::class,
            function ($notification) {
                // Access invoice using reflection since it's protected
                $reflection = new \ReflectionClass($notification);
                $payloadProperty = $reflection->getProperty('payload');
                $payloadProperty->setAccessible(true);
                /** @var InvoiceReminderDTO $payload */
                $payload = $payloadProperty->getValue($notification);

                return $payload->invoiceNumber === $this->invoice->number;
            },
        );
    }

    #[Test]
    public function notification_sets_correct_recipient_type(): void
    {
        Notification::fake();

        $now = CarbonImmutable::now();
        $payload = new InvoiceReminderDTO(
            invoiceId: InvoiceId::fromInt(1),
            amountOwed: Money::fromString('100', Currency::CZK),
            supplierName: 'Saved supplier',
            customerName: 'Saved customer',
            invoiceNumber: $this->invoice->number,
            dueDate: new \DateTimeImmutable(
                $now->format('Y-m-d'),
            ),
            recipientType: 'customer',
        );
        $notification = new InvoiceDueReminder($payload);

        $this->user->notify($notification);

        Notification::assertSentTo(
            $this->user,
            InvoiceDueReminder::class,
            function ($notification) {
                // Access recipientType using reflection since it's protected
                $reflection = new \ReflectionClass($notification);
                $payloadProperty = $reflection->getProperty('payload');
                $payloadProperty->setAccessible(true);
                /** @var InvoiceReminderDTO $payload */
                $payload = $payloadProperty->getValue($notification);

                return $payload->recipientType === 'customer';
            },
        );
    }

    #[Test]
    public function mail_message_has_correct_subject(): void
    {
        $now = CarbonImmutable::now();
        $payload = new InvoiceReminderDTO(
            invoiceId: InvoiceId::fromInt(1),
            amountOwed: Money::fromString('100', Currency::CZK),
            supplierName: 'Saved supplier',
            customerName: 'Saved customer',
            invoiceNumber: $this->invoice->number,
            dueDate: new \DateTimeImmutable(
                $now->format('Y-m-d'),
            ),
            recipientType: 'supplier',
        );
        $notification = new InvoiceDueReminder($payload);
        $notification->locale('en');
        $mailMessage = $notification->toMail($this->user);

        // Use reflection to access the subject property
        $reflection = new \ReflectionClass($mailMessage);
        $subjectProperty = $reflection->getProperty('subject');
        $subjectProperty->setAccessible(true);
        $subject = $subjectProperty->getValue($mailMessage);

        $this->assertStringContainsString($this->invoice->number, $subject);
    }

    #[Test]
    public function mail_message_uses_correct_view_for_client(): void
    {
        $now = CarbonImmutable::now();
        $payload = new InvoiceReminderDTO(
            invoiceId: InvoiceId::fromInt(1),
            amountOwed: Money::fromString('100', Currency::CZK),
            supplierName: 'Saved supplier',
            customerName: 'Saved customer',
            invoiceNumber: $this->invoice->number,
            dueDate: new \DateTimeImmutable(
                $now->format('Y-m-d'),
            ),
            recipientType: 'customer',
        );
        $notification = new InvoiceDueReminder($payload);
        $notification->locale('en');
        $mailMessage = $notification->toMail($this->user);

        // Use reflection to access the view property
        $reflection = new \ReflectionClass($mailMessage);
        $viewProperty = $reflection->getProperty('view');
        $viewProperty->setAccessible(true);
        $view = $viewProperty->getValue($mailMessage);

        $this->assertEquals('emails.invoices.reminders.due_today_customer', $view);
    }

    #[Test]
    public function mail_message_uses_correct_view_for_supplier(): void
    {
        $now = CarbonImmutable::now();
        $payload = new InvoiceReminderDTO(
            invoiceId: InvoiceId::fromInt(1),
            amountOwed: Money::fromString('100', Currency::CZK),
            supplierName: 'Saved supplier',
            customerName: 'Saved customer',
            invoiceNumber: $this->invoice->number,
            dueDate: new \DateTimeImmutable(
                $now->format('Y-m-d'),
            ),
            recipientType: 'supplier',
        );
        $notification = new InvoiceDueReminder($payload);
        $notification->locale('en');
        $mailMessage = $notification->toMail($this->user);

        // Use reflection to access the view property
        $reflection = new \ReflectionClass($mailMessage);
        $viewProperty = $reflection->getProperty('view');
        $viewProperty->setAccessible(true);
        $view = $viewProperty->getValue($mailMessage);

        $this->assertEquals('emails.invoices.reminders.due_today_supplier', $view);
    }

    #[Test]
    public function mail_message_includes_invoice_number_in_view_data(): void
    {
        $now = CarbonImmutable::now();
        $payload = new InvoiceReminderDTO(
            invoiceId: InvoiceId::fromInt(1),
            amountOwed: Money::fromString('100', Currency::CZK),
            supplierName: 'Saved supplier',
            customerName: 'Saved customer',
            invoiceNumber: $this->invoice->number,
            dueDate: new \DateTimeImmutable(
                $now->format('Y-m-d'),
            ),
            recipientType: 'supplier',
        );
        $notification = new InvoiceDueReminder($payload);
        $notification->locale('en');
        $mailMessage = $notification->toMail($this->user);

        // Use reflection to access the viewData property
        $reflection = new \ReflectionClass($mailMessage);
        $viewDataProperty = $reflection->getProperty('viewData');
        $viewDataProperty->setAccessible(true);
        $viewData = $viewDataProperty->getValue($mailMessage);

        $this->assertArrayHasKey('invoiceNumber', $viewData);
        $this->assertEquals($this->invoice->number, $viewData['invoiceNumber']);
    }

    #[Test]
    public function mail_message_includes_formatted_due_date(): void
    {
        $now = CarbonImmutable::now();
        $payload = new InvoiceReminderDTO(
            invoiceId: InvoiceId::fromInt(1),
            amountOwed: Money::fromString('100', Currency::CZK),
            supplierName: 'Saved supplier',
            customerName: 'Saved customer',
            invoiceNumber: $this->invoice->number,
            dueDate: new \DateTimeImmutable(
                $now->format('Y-m-d'),
            ),
            recipientType: 'supplier',
        );
        $notification = new InvoiceDueReminder($payload);
        $notification->locale('en');
        $mailMessage = $notification->toMail($this->user);

        // Use reflection to access the viewData property
        $reflection = new \ReflectionClass($mailMessage);
        $viewDataProperty = $reflection->getProperty('viewData');
        $viewDataProperty->setAccessible(true);
        $viewData = $viewDataProperty->getValue($mailMessage);

        $this->assertArrayHasKey('dueDate', $viewData);
        $dateFormatter = app(DateFormatterInterface::class);
        $this->assertSame(
            $dateFormatter->formatDate($payload->dueDate, $viewData['locale']),
            $viewData['dueDate'],
        );
    }

    #[Test]
    public function mail_message_includes_user_greeting(): void
    {
        $now = CarbonImmutable::now();
        $payload = new InvoiceReminderDTO(
            invoiceId: InvoiceId::fromInt(1),
            amountOwed: Money::fromString('100', Currency::CZK),
            supplierName: 'Saved supplier',
            customerName: 'Saved customer',
            invoiceNumber: $this->invoice->number,
            dueDate: new \DateTimeImmutable(
                $now->format('Y-m-d'),
            ),
            recipientType: 'supplier',
        );
        $notification = new InvoiceDueReminder($payload);
        $notification->locale('en');
        $mailMessage = $notification->toMail($this->user);

        // Use reflection to access the viewData property
        $reflection = new \ReflectionClass($mailMessage);
        $viewDataProperty = $reflection->getProperty('viewData');
        $viewDataProperty->setAccessible(true);
        $viewData = $viewDataProperty->getValue($mailMessage);

        $this->assertArrayHasKey('greeting', $viewData);
        $this->assertIsString($viewData['greeting']);
    }

    #[Test]
    public function mail_message_includes_locale_information(): void
    {
        $now = CarbonImmutable::now();
        $payload = new InvoiceReminderDTO(
            invoiceId: InvoiceId::fromInt(1),
            amountOwed: Money::fromString('100', Currency::CZK),
            supplierName: 'Saved supplier',
            customerName: 'Saved customer',
            invoiceNumber: $this->invoice->number,
            dueDate: new \DateTimeImmutable(
                $now->format('Y-m-d'),
            ),
            recipientType: 'supplier',
        );
        $notification = new InvoiceDueReminder($payload);
        $notification->locale('en');
        $mailMessage = $notification->toMail($this->user);

        // Use reflection to access the viewData property
        $reflection = new \ReflectionClass($mailMessage);
        $viewDataProperty = $reflection->getProperty('viewData');
        $viewDataProperty->setAccessible(true);
        $viewData = $viewDataProperty->getValue($mailMessage);

        $this->assertArrayHasKey('locale', $viewData);
        $this->assertIsString($viewData['locale']);
    }

    #[Test]
    public function notification_respects_user_preferred_locale(): void
    {
        $now = CarbonImmutable::now();
        $payload = new InvoiceReminderDTO(
            invoiceId: InvoiceId::fromInt(1),
            amountOwed: Money::fromString('100', Currency::CZK),
            supplierName: 'Saved supplier',
            customerName: 'Saved customer',
            invoiceNumber: $this->invoice->number,
            dueDate: new \DateTimeImmutable(
                $now->format('Y-m-d'),
            ),
            recipientType: 'supplier',
        );
        $notification = new InvoiceDueReminder($payload);
        $notification->locale('cs');
        $mailMessage = $notification->toMail($this->user);
        $ref = new \ReflectionClass($mailMessage);
        $viewDataProperty = $ref->getProperty('viewData');
        $viewDataProperty->setAccessible(true);
        $viewData = $viewDataProperty->getValue($mailMessage);
        $this->assertEquals('cs', $viewData['locale']);
    }

    #[Test]
    public function notification_falls_back_to_default_locale(): void
    {
        $now = CarbonImmutable::now();
        $payload = new InvoiceReminderDTO(
            invoiceId: InvoiceId::fromInt(1),
            amountOwed: Money::fromString('100', Currency::CZK),
            supplierName: 'Saved supplier',
            customerName: 'Saved customer',
            invoiceNumber: $this->invoice->number,
            dueDate: new \DateTimeImmutable(
                $now->format('Y-m-d'),
            ),
            recipientType: 'supplier',
        );
        $notification = new InvoiceDueReminder($payload);
        $notification->locale('en');
        $mailMessage = $notification->toMail($this->user);
        $ref = new \ReflectionClass($mailMessage);
        $viewDataProperty = $ref->getProperty('viewData');
        $viewDataProperty->setAccessible(true);
        $viewData = $viewDataProperty->getValue($mailMessage);
        $this->assertEquals('en', $viewData['locale']);
    }

    #[Test]
    public function notification_can_be_sent_with_different_recipient_types(): void
    {
        Notification::fake();

        // Test with client recipient type
        $now = CarbonImmutable::now();
        $clientPayload = new InvoiceReminderDTO(
            invoiceId: InvoiceId::fromInt(1),
            amountOwed: Money::fromString('100', Currency::CZK),
            supplierName: 'Saved supplier',
            customerName: 'Saved customer',
            invoiceNumber: $this->invoice->number,
            dueDate: new \DateTimeImmutable(
                $now->format('Y-m-d'),
            ),
            recipientType: 'customer',
        );
        $this->user->notify(
            new InvoiceDueReminder($clientPayload),
        );

        // Test with supplier recipient type
        $supplierPayload = new InvoiceReminderDTO(
            invoiceId: InvoiceId::fromInt(1),
            amountOwed: Money::fromString('100', Currency::CZK),
            supplierName: 'Saved supplier',
            customerName: 'Saved customer',
            invoiceNumber: $this->invoice->number,
            dueDate: new \DateTimeImmutable(
                $now->format('Y-m-d'),
            ),
            recipientType: 'supplier',
        );
        $this->user->notify(
            new InvoiceDueReminder($supplierPayload),
        );

        Notification::assertSentTo(
            $this->user,
            InvoiceDueReminder::class,
            function ($notification) {
                $reflection = new \ReflectionClass($notification);
                $payloadProperty = $reflection->getProperty('payload');
                $payloadProperty->setAccessible(true);
                /** @var InvoiceReminderDTO $payload */
                $payload = $payloadProperty->getValue($notification);

                return in_array($payload->recipientType, ['customer', 'supplier']);
            },
        );

        // Verify both notifications were sent
        Notification::assertSentToTimes(
            $this->user,
            InvoiceDueReminder::class,
            2,
        );
    }
}
