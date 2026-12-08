<?php

declare(strict_types=1);

namespace App\Livewire\Party;

use App\Application\Party\Commands\ArchiveContact;
use App\Application\Party\Commands\RestoreContact;
use App\Domain\Party\ValueObjects\ContactId;

/**
 * Archiving and restoring a contact, shared by its detail and the list.
 */
trait ArchivesContacts
{
    use ArchivesParties;

    public function askArchive(int $id): void
    {
        $this->requireAllowed(ArchiveContact::class);
        $this->clearMessages();
        $this->archiving = $id;
    }

    public function cancelArchive(): void
    {
        $this->requireAllowed(ArchiveContact::class);
        $this->archiving = null;
    }

    public function archive(): void
    {
        $this->requireAllowed(ArchiveContact::class);
        if ($this->archiving === null) {
            return;
        }

        $this->runUseCase(
            new ArchiveContact(
                $this->userId(),
                ContactId::fromInt($this->archiving),
            ),
        );
        $this->archiving = null;
        $this->successMessage = __('contacts.messages.archived');
    }

    protected function restoreContact(ContactId $id): void
    {
        $this->restoreParty(
            new RestoreContact($this->userId(), $id),
            __('contacts.messages.restored'),
            fn (int $limit): string => __('contacts.messages.limit_exceeded', ['limit' => $limit]),
        );
    }
}
