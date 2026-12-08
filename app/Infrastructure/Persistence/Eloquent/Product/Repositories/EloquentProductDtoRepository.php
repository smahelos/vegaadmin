<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Product\Repositories;

use App\Domain\Product\Contracts\ProductDtoReadRepositoryInterface;
use App\Domain\Product\Contracts\ProductDtoWriteRepositoryInterface;
use App\Domain\Product\DTO\ProductDTO;
use App\Domain\Product\DTO\ProductSearch;
use App\Domain\Product\DTO\ProductWriteData;
use App\Domain\Product\Enums\ProductSort;
use App\Domain\Product\ValueObjects\ProductId;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Pagination\DTO\PageRequest;
use App\Domain\Shared\Pagination\DTO\PaginatedResult;
use App\Domain\User\ValueObjects\UserId;
use App\Infrastructure\Persistence\Eloquent\Product\Mappers\EloquentProductMapper;
use App\Models\Product;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Expression;

final class EloquentProductDtoRepository implements ProductDtoReadRepositoryInterface, ProductDtoWriteRepositoryInterface
{
    private const RELATIONS = [
        'category',
        'tax',
        'invoices',
    ];

    public function __construct(
        private readonly EloquentProductMapper $mapper,
    ) {}

    public function findById(ProductId $id, ReadScope $scope): ?ProductDTO
    {
        $product = $this->ownedQuery($id, $scope->owner);
        $product->with(self::RELATIONS);
        $found = $product->first();

        return $found === null ? null : $this->mapper->toDto($found);
    }

    public function search(
        ReadScope $scope,
        ProductSearch $search,
        PageRequest $page,
    ): PaginatedResult {
        $query = Product::query();
        $query->where('user_id', $scope->owner->value);
        $query->with(self::RELATIONS);
        if ($search->term !== null && $search->term !== '') {
            $term = '%' . $search->term . '%';
            $query->where(
                function (Builder $matches) use ($term): void {
                    $matches->where(
                        'name',
                        'like',
                        $term,
                    );
                    $matches->orWhere(
                        'description',
                        'like',
                        $term,
                    );
                },
            );
        }
        if ($search->archived) {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }
        if ($search->currency !== null) {
            $query->where('currency', $search->currency->value);
        }
        if ($search->excluded !== []) {
            $query->whereNotIn(
                'id',
                array_map(
                    fn (ProductId $id): int => $id->value,
                    $search->excluded,
                ),
            );
        }
        $column = $search->sort->value;
        if ($search->sort === ProductSort::INVOICES) {
            // A product on two lines of one invoice counts once
            $query->withAggregate(
                'invoices as invoices_count',
                new Expression('distinct issued_documents.id'),
                'count',
            );
            $column = 'invoices_count';
        }
        $query->orderBy($column, $search->ascending ? 'asc' : 'desc');
        $found = $query->paginate(
            $page->perPage(),
            ['*'],
            'page',
            $page->page(),
        );

        return new PaginatedResult(
            array_map(
                fn (Product $product): ProductDTO => $this->mapper->toDto($product),
                $found->items(),
            ),
            $found->total(),
            $found->perPage(),
            $found->currentPage(),
        );
    }

    public function create(WriteScope $scope, ProductWriteData $writeData): ProductDTO
    {
        $attributes = $writeData->toArray();
        $attributes['user_id'] = $scope->owner->value;
        $product = Product::create($attributes);

        return $this->mapper->toDto($product);
    }

    public function update(
        ProductId $id,
        WriteScope $scope,
        ProductWriteData $writeData,
    ): ProductDTO {
        $query = $this->ownedQuery($id, $scope->owner);
        $product = $query->firstOrFail();
        $attributes = $writeData->toArray();
        unset($attributes['user_id']);
        $product->update($attributes);
        $product->load(self::RELATIONS);

        return $this->mapper->toDto($product);
    }

    public function archive(
        ProductId $id,
        WriteScope $scope,
        DateTimeImmutable $archived,
    ): void {
        $query = $this->ownedQuery($id, $scope->owner);
        $query->update(['archived_at' => $archived]);
    }

    public function restore(ProductId $id, WriteScope $scope): void
    {
        $query = $this->ownedQuery($id, $scope->owner);
        $query->update(['archived_at' => null]);
    }

    /**
     * @return Builder<Product>
     */
    private function ownedQuery(ProductId $id, UserId $owner): Builder
    {
        $query = Product::query();
        $query->whereKey($id->value);
        $query->where('user_id', $owner->value);

        return $query;
    }
}
