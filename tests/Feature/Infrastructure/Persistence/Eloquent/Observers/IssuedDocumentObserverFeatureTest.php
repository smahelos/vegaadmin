<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure\Persistence\Eloquent\Observers;

use App\Domain\User\Events\UserDataChanged;
use App\Models\IssuedDocument;
use App\Models\IssuedDocumentLine;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class IssuedDocumentObserverFeatureTest extends TestCase
{
    #[Test]
    public function changing_the_note_keeps_the_items(): void
    {
        $invoiceFactory = IssuedDocument::factory();
        $invoice = $invoiceFactory->create(['note' => null]);
        $invoiceProductFactory = IssuedDocumentLine::factory();
        $invoiceProductFactory = $invoiceProductFactory->count(2);
        $invoiceProductFactory->create(['document_id' => $invoice->id]);

        $invoice->update(['note' => 'Děkujeme za spolupráci']);

        $invoiceProductQuery = IssuedDocumentLine::where('document_id', $invoice->id);
        $this->assertSame(
            2,
            $invoiceProductQuery->count(),
        );
    }

    #[Test]
    public function creating_an_invoice_publishes_user_data_changed(): void
    {
        Event::fake([UserDataChanged::class]);

        $invoiceFactory = IssuedDocument::factory();
        $invoice = $invoiceFactory->create();

        Event::assertDispatched(
            UserDataChanged::class,
            fn (UserDataChanged $event): bool => $event->userId === (int) $invoice->user_id,
        );
    }

    #[Test]
    public function changing_the_amount_publishes_user_data_changed(): void
    {
        $invoiceFactory = IssuedDocument::factory();
        $invoice = $invoiceFactory->create();
        Event::fake([UserDataChanged::class]);

        $invoice->update(['total' => 4321]);

        Event::assertDispatched(UserDataChanged::class);
    }

    #[Test]
    public function changing_only_the_note_publishes_nothing(): void
    {
        $invoiceFactory = IssuedDocument::factory();
        $invoice = $invoiceFactory->create();
        Event::fake([UserDataChanged::class]);

        $invoice->update(['note' => 'Poznámka']);

        Event::assertNotDispatched(UserDataChanged::class);
    }
}
