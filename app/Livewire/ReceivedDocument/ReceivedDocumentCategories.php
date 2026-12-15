<?php

declare(strict_types=1);

namespace App\Livewire\ReceivedDocument;

use App\Application\ReceivedDocument\Commands\CreateReceivedDocumentCategory;
use App\Application\ReceivedDocument\Commands\RemoveReceivedDocumentCategory;
use App\Application\ReceivedDocument\Commands\RestoreReceivedDocumentCategory;
use App\Application\ReceivedDocument\Commands\UpdateReceivedDocumentCategory;
use App\Application\ReceivedDocument\Queries\ListReceivedDocumentCategories;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryWriteData;
use App\Domain\ReceivedDocument\Exceptions\ReceivedDocumentCategoryNameTakenException;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\Shared\Pagination\DTO\PageRequest;
use App\Domain\Shared\Pagination\DTO\PaginatedResult;
use App\Livewire\Shared\ActsForUser;
use App\Livewire\Shared\Paginates;
use App\Livewire\Shared\Sorts;
use App\Livewire\Shared\ThrottlesCreation;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The user's active or archived categories of received documents, a page at a time: adding, renaming, removing
 * (deleted when unused, archived when used) and restoring (PRD_RECEIVED_DOCUMENTS section 5).
 */
final class ReceivedDocumentCategories extends Component
{
    use ActsForUser;
    use Paginates;
    use Sorts;
    use ThrottlesCreation;

    private const PER_PAGE = 10;

    #[Url]
    public bool $archived = false;

    public string $name = '';

    #[Locked]
    public ?int $editingId = null;

    public string $editName = '';

    /** The category whose removal waits in the dialog for the user's confirmation. */
    #[Locked]
    public ?int $removing = null;

    public ?string $errorMessage = null;

    public ?string $successMessage = null;

    /** Only the name sorts; the key is kept so the shared sort header and URL work as in the other lists. */
    #[Url(as: 'sort')]
    public string $orderBy = 'name';

    #[Url(as: 'direction')]
    public bool $orderAsc = true;

    public function mount(): void
    {
        $this->requireAllowed(ListReceivedDocumentCategories::class);
    }

    /** A message belongs to the action that set it. */
    public function hydrate(): void
    {
        $this->errorMessage = null;
        $this->successMessage = null;
    }

    public function showArchived(bool $archived): void
    {
        $this->archived = $archived;
        $this->cancel();
        $this->resetPage();
    }

    public function create(): void
    {
        $this->requireAllowed(CreateReceivedDocumentCategory::class);
        $this->name = trim($this->name);
        $this->validate(
            ['name' => 'required|string|max:255'],
            [],
            ['name' => __('received_documents.categories.fields.name')],
        );
        $this->errorMessage = $this->creationThrottled();
        if ($this->errorMessage !== null) {
            return;
        }

        try {
            $this->runUseCase(
                new CreateReceivedDocumentCategory(
                    $this->userId(),
                    new ReceivedDocumentCategoryWriteData($this->name),
                ),
            );
        } catch (ReceivedDocumentCategoryNameTakenException $e) {
            $this->addError(
                'name',
                $this->nameTakenMessage($e),
            );

            return;
        }

        $this->name = '';
        $this->successMessage = __('received_documents.categories.messages.created');
    }

    public function edit(int $id): void
    {
        $this->requireAllowed(UpdateReceivedDocumentCategory::class);
        $this->resetErrorBag();
        $category = $this->find($id);
        $this->editingId = $category->id->value;
        $this->editName = $category->name;
    }

    public function save(): void
    {
        $this->requireAllowed(UpdateReceivedDocumentCategory::class);
        if ($this->editingId === null) {
            return;
        }
        $this->editName = trim($this->editName);
        $this->validate(
            ['editName' => 'required|string|max:255'],
            [],
            ['editName' => __('received_documents.categories.fields.name')],
        );

        try {
            $this->runUseCase(
                new UpdateReceivedDocumentCategory(
                    $this->userId(),
                    ReceivedDocumentCategoryId::fromInt($this->editingId),
                    new ReceivedDocumentCategoryWriteData($this->editName),
                ),
            );
        } catch (ReceivedDocumentCategoryNameTakenException $e) {
            $this->addError(
                'editName',
                $this->nameTakenMessage($e),
            );

            return;
        }

        $this->cancel();
        $this->successMessage = __('received_documents.categories.messages.updated');
    }

    public function cancel(): void
    {
        $this->editingId = null;
        $this->editName = '';
        $this->resetErrorBag();
    }

    public function confirmRemove(int $id): void
    {
        $this->requireAllowed(RemoveReceivedDocumentCategory::class);
        $this->removing = $id;
    }

    public function cancelRemove(): void
    {
        $this->removing = null;
    }

    public function remove(): void
    {
        $this->requireAllowed(RemoveReceivedDocumentCategory::class);
        if ($this->removing === null) {
            return;
        }

        $removal = $this->runUseCase(
            new RemoveReceivedDocumentCategory(
                $this->userId(),
                ReceivedDocumentCategoryId::fromInt($this->removing),
            ),
        );
        $this->removing = null;
        $this->cancel();
        $this->successMessage = __('received_documents.categories.messages.' . $removal->value);
    }

    public function restore(int $id): void
    {
        $this->requireAllowed(RestoreReceivedDocumentCategory::class);
        $this->runUseCase(
            new RestoreReceivedDocumentCategory(
                $this->userId(),
                ReceivedDocumentCategoryId::fromInt($id),
            ),
        );
        $this->successMessage = __('received_documents.categories.messages.restored');
    }

    public function render(): View
    {
        $categories = $this->categories();
        // Removing or restoring the last row of the last page leaves that page empty; show the new last page.
        if ($categories->items() === [] && $this->getPage() > 1) {
            $this->setPage(
                max(
                    1,
                    (int) ceil($categories->total() / self::PER_PAGE),
                ),
            );
            $categories = $this->categories();
        }
        $removingName = null;
        foreach ($categories->items() as $category) {
            if ($category->id->value === $this->removing) {
                $removingName = $category->name;
            }
        }

        return view(
            'livewire.received-document.received-document-categories',
            [
                'categories' => $this->paginator($categories),
                'removingName' => $removingName,
            ],
        );
    }

    /** @return PaginatedResult<ReceivedDocumentCategoryDTO> */
    private function categories(): PaginatedResult
    {
        return $this->runUseCase(
            new ListReceivedDocumentCategories(
                $this->userId(),
                $this->archived,
                new PageRequest($this->getPage(), self::PER_PAGE),
                $this->orderAsc,
            ),
        );
    }

    /** The rename button is on the current page, so the category is found there. */
    private function find(int $id): ReceivedDocumentCategoryDTO
    {
        $categories = $this->categories();
        foreach ($categories->items() as $category) {
            if ($category->id->value === $id) {
                return $category;
            }
        }

        abort(404);
    }

    private function nameTakenMessage(ReceivedDocumentCategoryNameTakenException $e): string
    {
        if ($e->archived) {
            return __(
                'received_documents.categories.validation.name_taken_archived',
            );
        }

        return __('received_documents.categories.validation.name_taken');
    }

    /** @return array<string, string> */
    protected function sortableColumns(): array
    {
        return ['name' => 'name'];
    }

    protected function defaultSort(): string
    {
        return 'name';
    }
}
