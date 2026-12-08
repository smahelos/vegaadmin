<?php

declare(strict_types=1);

namespace App\Livewire\Party;

use App\Application\Party\Commands\ArchiveContact;
use App\Application\Party\Commands\RestoreContact;
use App\Application\Party\Queries\ListContacts;
use App\Domain\Party\ValueObjects\ContactId;
use App\Domain\Shared\Pagination\DTO\PageRequest;
use App\Domain\Shared\Pagination\DTO\PaginatedResult;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class ContactList extends Component
{
    use ArchivesParties;
    use ListsParties;

    public function archive(int $id): void
    {
        $this->requireAllowed(ArchiveContact::class);
        $this->clearMessages();
        $this->runUseCase(
            new ArchiveContact(
                $this->userId(),
                ContactId::fromInt($id),
            ),
        );
        $this->successMessage = __('contacts.messages.archived');
    }

    public function restore(int $id): void
    {
        $this->requireAllowed(RestoreContact::class);
        $this->restoreParty(
            new RestoreContact(
                $this->userId(),
                ContactId::fromInt($id),
            ),
            __('contacts.messages.restored'),
            fn (int $limit): string => __('contacts.messages.limit_exceeded', ['limit' => $limit]),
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
