<?php

declare(strict_types=1);

namespace App\Livewire\Party;

use App\Application\Party\Commands\RestoreContact;
use App\Application\Party\Queries\ListContacts;
use App\Domain\Party\ValueObjects\ContactId;
use App\Domain\Shared\Pagination\DTO\PageRequest;
use App\Domain\Shared\Pagination\DTO\PaginatedResult;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class ContactList extends Component
{
    use ArchivesContacts;
    use ListsParties;

    public function restore(int $id): void
    {
        $this->requireAllowed(RestoreContact::class);
        $this->restoreContact(
            ContactId::fromInt($id),
        );
    }

    public function render(): View
    {
        $this->requireAllowed(ListContacts::class);
        $owner = $this->userId();
        $search = $this->partySearch();
        $contacts = $this->listPage(
            fn (PageRequest $page): PaginatedResult => $this->runUseCase(
                new ListContacts(
                    $owner,
                    $search,
                    $page,
                ),
            ),
        );

        return view(
            'livewire.party.contact-list',
            ['contacts' => $this->paginator($contacts)],
        );
    }
}
