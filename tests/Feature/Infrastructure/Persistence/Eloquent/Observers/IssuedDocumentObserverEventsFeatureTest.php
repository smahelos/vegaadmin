<?php

namespace Tests\Feature\Infrastructure\Persistence\Eloquent\Observers;

use App\Domain\User\Events\UserDataChanged;
use App\Infrastructure\Persistence\Eloquent\Invoice\Observers\IssuedDocumentObserver;
use App\Models\IssuedDocument;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests verifying that IssuedDocumentObserver dispatches UserDataChanged events
 * for create, update (only when specific fields are dirty) and delete operations.
 */
class IssuedDocumentObserverEventsFeatureTest extends TestCase
{
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $userFactory = User::factory();
        $this->user = $userFactory->create();
    }

    #[Test]
    public function created_dispatches_user_data_changed_event(): void
    {
        Event::fake([UserDataChanged::class]);

        $invoiceFactory = IssuedDocument::factory();
        $invoice = $invoiceFactory->create(
            [
                'user_id' => $this->user->id,
                'total' => 100,
            ],
        );

        // Observer triggers on model event automatically
        Event::assertDispatched(
            UserDataChanged::class,
            function ($event) use ($invoice) {
                return $event->userId === $invoice->user_id && $event->changeType === 'invoice';
            },
        );
    }

    #[Test]
    public function updated_dispatches_event_only_when_watched_fields_dirty(): void
    {
        $invoiceFactory = IssuedDocument::factory();
        $invoice = $invoiceFactory->create(
            [
                'user_id' => $this->user->id,
                'total' => 100,
                'due_in' => 14,
            ],
        );

        // Case 1: update non-watched field (note) should NOT dispatch
        Event::fake([UserDataChanged::class]);
        $invoice->note = 'Just a note';
        $invoice->save();
        Event::assertNotDispatched(UserDataChanged::class);

        // Case 2: update watched field (total)
        Event::fake([UserDataChanged::class]);
        $invoice->total = 150; // dirty field watched by observer
        $invoice->save();
        Event::assertDispatched(
            UserDataChanged::class,
            function ($event) use ($invoice) {
                return $event->userId === $invoice->user_id && $event->changeType === 'invoice';
            },
        );
    }

    #[Test]
    public function deleted_dispatches_user_data_changed_event(): void
    {
        $invoiceFactory = IssuedDocument::factory();
        $invoice = $invoiceFactory->create([
            'user_id' => $this->user->id,
            'total' => 50,
        ]);

        Event::fake([UserDataChanged::class]);
        $invoice->delete();

        Event::assertDispatched(
            UserDataChanged::class,
            function ($event) use ($invoice) {
                return $event->userId === $invoice->user_id && $event->changeType === 'invoice';
            },
        );
    }
}
