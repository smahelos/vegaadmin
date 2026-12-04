<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Invoice\Observers;

use App\Domain\Shared\Events\Contracts\EventPublisherInterface;
use App\Domain\User\Events\UserDataChanged;
use App\Models\IssuedDocument;

final class IssuedDocumentObserver
{
    public function __construct(private readonly EventPublisherInterface $events) {}

    public function created(IssuedDocument $invoice): void
    {
        $this->publishUserDataChanged($invoice);
    }

    public function updated(IssuedDocument $invoice): void
    {
        if (
            $invoice->isDirty(
                [
                    'total',
                    'payment_status',
                    'issue_date',
                    'due_in',
                ],
            )
        ) {
            $this->publishUserDataChanged($invoice);
        }
    }

    public function deleted(IssuedDocument $invoice): void
    {
        $this->publishUserDataChanged($invoice);
    }

    private function publishUserDataChanged(IssuedDocument $invoice): void
    {
        if ($invoice->user_id) {
            $this->events->publish(
                new UserDataChanged((int) $invoice->user_id, 'invoice'),
            );
        }
    }
}
