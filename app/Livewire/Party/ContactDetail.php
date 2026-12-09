<?php

declare(strict_types=1);

namespace App\Livewire\Party;

use App\Application\Party\Commands\RestoreContact;
use App\Application\Party\Queries\GetContact;
use App\Domain\Party\ValueObjects\ContactId;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The detail of a contact with archiving and restoring. The page has found the contact before mounting it.
 */
final class ContactDetail extends Component
{
    use ArchivesContacts {
        askArchive as private askArchiveOf;
    }
    use ProvidesPartyOptions;

    #[Locked]
    public int $contactId;

    public function mount(int $contactId): void
    {
        $this->requireAllowed(GetContact::class);
        $this->contactId = $contactId;
    }

    /** The detail archives only the contact it shows. */
    public function askArchive(): void
    {
        $this->askArchiveOf($this->contactId);
    }

    public function restore(): void
    {
        $this->requireAllowed(RestoreContact::class);
        $this->restoreContact($this->currentId());
    }

    public function render(): View
    {
        return view(
            'livewire.party.contact-detail',
            [
                'contact' => $this->runUseCase(
                    new GetContact(
                        $this->userId(),
                        $this->currentId(),
                    ),
                ),
                'countries' => $this->countryOptions(),
            ],
        );
    }

    private function currentId(): ContactId
    {
        return ContactId::fromInt($this->contactId);
    }
}
