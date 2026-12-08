<?php

declare(strict_types=1);

namespace App\Livewire\Product;

use App\Application\Product\Commands\ArchiveProduct;
use App\Application\Product\Commands\RestoreProduct;
use App\Application\Product\Queries\ListProducts;
use App\Domain\Product\DTO\ProductSearch;
use App\Domain\Product\Enums\ProductSort;
use App\Domain\Product\ValueObjects\ProductId;
use App\Domain\Shared\Pagination\DTO\PageRequest;
use App\Domain\User\Exceptions\EntityLimitExceededException;
use App\Livewire\Shared\ActsForUser;
use App\Livewire\Shared\Paginates;
use App\Livewire\Shared\Sorts;
use App\Livewire\Shared\ThrottlesCreation;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The user's active or archived products with search and sorting; a row archives or restores its product.
 */
final class ProductList extends Component
{
    use ActsForUser;
    use Paginates;
    use Sorts;
    use ThrottlesCreation;

    private const PER_PAGE = 10;

    private const SORTS = [
        ProductSort::CREATED,
        ProductSort::NAME,
        ProductSort::CATEGORY,
        ProductSort::PRICE,
        ProductSort::TAX,
        ProductSort::INVOICES,
    ];

    #[Url]
    public string $search = '';

    #[Url]
    public bool $archived = false;

    #[Url(as: 'sort')]
    public string $orderBy = 'created_at';

    #[Url(as: 'direction')]
    public bool $orderAsc = false;

    public ?string $errorMessage = null;

    public ?string $successMessage = null;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function showArchived(bool $archived): void
    {
        $this->archived = $archived;
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->resetPage();
    }

    public function archive(int $id): void
    {
        $this->requireAllowed(ArchiveProduct::class);
        $this->runUseCase(
            new ArchiveProduct(
                $this->userId(),
                ProductId::fromInt($id),
            ),
        );
        $this->errorMessage = null;
        $this->successMessage = __('products.messages.archived');
    }

    public function restore(int $id): void
    {
        $this->requireAllowed(RestoreProduct::class);
        $this->successMessage = null;

        $this->errorMessage = $this->creationThrottled();
        if ($this->errorMessage !== null) {
            return;
        }

        try {
            $this->runUseCase(
                new RestoreProduct(
                    $this->userId(),
                    ProductId::fromInt($id),
                ),
            );
        } catch (EntityLimitExceededException $e) {
            $this->errorMessage = __('products.messages.limit_exceeded', ['limit' => $e->limit]);

            return;
        }

        $this->successMessage = __('products.messages.restored');
    }

    protected function sortableColumns(): array
    {
        $columns = [];
        foreach (self::SORTS as $sort) {
            $columns[$sort->value] = $sort->value;
        }

        return $columns;
    }

    protected function defaultSort(): string
    {
        return ProductSort::CREATED->value;
    }

    public function render(): View
    {
        $this->requireAllowed(ListProducts::class);
        $owner = $this->userId();
        $search = new ProductSearch(
            $this->search,
            $this->archived,
            ProductSort::from($this->sortColumn()),
            $this->orderAsc,
            [],
            null,
        );
        $products = $this->runUseCase(
            new ListProducts(
                $owner,
                $search,
                new PageRequest($this->getPage(), self::PER_PAGE),
            ),
        );
        // Archiving or restoring the last row of the last page leaves that page empty; show the new last page.
        if ($products->items() === [] && $this->getPage() > 1) {
            $this->setPage(
                max(
                    1,
                    (int) ceil($products->total() / self::PER_PAGE),
                ),
            );
            $products = $this->runUseCase(
                new ListProducts(
                    $owner,
                    $search,
                    new PageRequest($this->getPage(), self::PER_PAGE),
                ),
            );
        }

        return view(
            'livewire.product.product-list',
            ['products' => $this->paginator($products)],
        );
    }
}
