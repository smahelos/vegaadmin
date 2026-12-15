<?php

declare(strict_types=1);

namespace App\Livewire\ReceivedDocument;

use App\Application\ReceivedDocument\Presenters\ReceivedDocumentPresenter;
use App\Application\ReceivedDocument\Queries\ListReceivedDocuments;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentSearch;
use App\Domain\ReceivedDocument\Enums\ReceivedDocumentSort;
use App\Domain\ReceivedDocument\Enums\ReceivedDocumentType;
use App\Domain\Shared\Pagination\DTO\PageRequest;
use App\Livewire\Shared\ActsForUser;
use App\Livewire\Shared\Paginates;
use App\Livewire\Shared\Sorts;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The owner's received documents of all types or of one, newest date first (PRD_RECEIVED_DOCUMENTS section 6).
 */
final class ReceivedDocumentList extends Component
{
    use ActsForUser;
    use Paginates;
    use Sorts;

    private const PER_PAGE = 10;

    #[Url]
    public string $type = '';

    #[Url(as: 'sort')]
    public string $orderBy = 'date';

    #[Url(as: 'direction')]
    public bool $orderAsc = false;

    public function updatingType(): void
    {
        $this->resetPage();
    }

    protected function sortableColumns(): array
    {
        $columns = [];
        foreach (ReceivedDocumentSort::cases() as $sort) {
            $columns[$sort->value] = $sort->value;
        }

        return $columns;
    }

    protected function defaultSort(): string
    {
        return ReceivedDocumentSort::DATE->value;
    }

    public function resetFilters(): void
    {
        $this->type = '';
        $this->resetPage();
    }

    public function render(ReceivedDocumentPresenter $presenter): View
    {
        $this->requireAllowed(ListReceivedDocuments::class);
        $type = ReceivedDocumentType::tryFrom($this->type);
        abort_if($this->type !== '' && $type === null, 404);
        $documents = $this->runUseCase(
            new ListReceivedDocuments(
                $this->userId(),
                new ReceivedDocumentSearch(
                    $type,
                    ReceivedDocumentSort::from($this->sortColumn()),
                    $this->orderAsc,
                ),
                new PageRequest($this->getPage(), self::PER_PAGE),
            ),
        );

        return view(
            'livewire.received-document.received-document-list',
            [
                'documents' => $this->paginator($documents),
                'types' => ReceivedDocumentType::cases(),
                'presenter' => $presenter,
            ],
        );
    }
}
