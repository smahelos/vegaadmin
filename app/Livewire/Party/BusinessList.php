<?php

declare(strict_types=1);

namespace App\Livewire\Party;

use App\Application\Party\Commands\ArchiveBusiness;
use App\Application\Party\Commands\RestoreBusiness;
use App\Application\Party\Queries\FindDefaultBusiness;
use App\Application\Party\Queries\ListBusinesses;
use App\Domain\Party\ValueObjects\BusinessId;
use App\Domain\Shared\Pagination\DTO\PageRequest;
use App\Domain\Shared\Pagination\DTO\PaginatedResult;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class BusinessList extends Component
{
    use ArchivesBusinesses;
    use ListsParties;

    public function archive(int $id): void
    {
        $this->requireAllowed(ArchiveBusiness::class);
        $this->archiveBusiness(
            BusinessId::fromInt($id),
        );
    }

    public function restore(int $id): void
    {
        $this->requireAllowed(RestoreBusiness::class);
        $this->restoreBusiness(
            BusinessId::fromInt($id),
        );
    }

    public function render(): View
    {
        $this->requireAllowed(ListBusinesses::class);
        $owner = $this->userId();
        $search = $this->partySearch();
        $businesses = $this->listPage(
            fn (PageRequest $page): PaginatedResult => $this->runUseCase(
                new ListBusinesses(
                    $owner,
                    $search,
                    $page,
                ),
            ),
        );

        return view(
            'livewire.party.business-list',
            [
                'businesses' => $this->paginator($businesses),
                'defaultId' => $this->runUseCase(
                    new FindDefaultBusiness($owner),
                ),
                'newDefaultOptions' => $this->newDefaultOptions(),
            ],
        );
    }
}
