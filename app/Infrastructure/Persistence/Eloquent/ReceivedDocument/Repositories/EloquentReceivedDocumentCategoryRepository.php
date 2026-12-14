<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\ReceivedDocument\Repositories;

use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentCategoryReadRepositoryInterface;
use App\Domain\ReceivedDocument\Contracts\ReceivedDocumentCategoryWriteRepositoryInterface;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryDTO;
use App\Domain\ReceivedDocument\DTO\ReceivedDocumentCategoryWriteData;
use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\Shared\Authorization\ValueObjects\ReadScope;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Pagination\DTO\PageRequest;
use App\Domain\Shared\Pagination\DTO\PaginatedResult;
use App\Infrastructure\Persistence\Eloquent\ReceivedDocument\Mappers\EloquentReceivedDocumentCategoryMapper;
use App\Models\ReceivedDocument;
use App\Models\ReceivedDocumentCategory;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;

final class EloquentReceivedDocumentCategoryRepository implements ReceivedDocumentCategoryReadRepositoryInterface, ReceivedDocumentCategoryWriteRepositoryInterface
{
    public function findById(ReceivedDocumentCategoryId $id, ReadScope $scope): ?ReceivedDocumentCategoryDTO
    {
        $query = $this->owned($scope->owner->value);
        $query->whereKey($id->value);
        $category = $query->first();

        return $category === null ? null : EloquentReceivedDocumentCategoryMapper::toDTO($category);
    }

    public function findByName(string $name, ReadScope $scope): ?ReceivedDocumentCategoryDTO
    {
        $query = $this->owned($scope->owner->value);
        $query->where('name', $name);
        $category = $query->first();

        return $category === null ? null : EloquentReceivedDocumentCategoryMapper::toDTO($category);
    }

    public function listForOwner(
        ReadScope $scope,
        bool $archived,
        PageRequest $page,
        bool $ascending,
    ): PaginatedResult {
        $query = $this->owned($scope->owner->value);
        if ($archived) {
            $query->whereNotNull('archived_at');
        } else {
            $query->whereNull('archived_at');
        }
        $direction = $ascending ? 'asc' : 'desc';
        $query->orderBy('name', $direction);
        $query->orderBy('id', $direction);
        $found = $query->paginate(
            $page->perPage(),
            ['*'],
            'page',
            $page->page(),
        );

        return new PaginatedResult(
            array_map(
                fn (ReceivedDocumentCategory $category): ReceivedDocumentCategoryDTO => EloquentReceivedDocumentCategoryMapper::toDTO($category),
                $found->items(),
            ),
            $found->total(),
            $found->perPage(),
            $found->currentPage(),
        );
    }

    public function listSelectable(
        ReadScope $scope,
        ?string $term,
        ?ReceivedDocumentCategoryId $kept,
    ): array {
        $query = $this->owned($scope->owner->value);
        $query->where(
            function (Builder $selectable) use ($kept): void {
                $selectable->whereNull('archived_at');
                if ($kept !== null) {
                    $selectable->orWhere('id', $kept->value);
                }
            },
        );
        if ($term !== null && $term !== '') {
            $query->where(
                'name',
                'like',
                '%' . $term . '%',
            );
        }
        $query->orderBy('name');
        $query->orderBy('id');
        $categories = [];
        foreach ($query->get() as $category) {
            $categories[] = EloquentReceivedDocumentCategoryMapper::toDTO($category);
        }

        return $categories;
    }

    public function isUsed(ReceivedDocumentCategoryId $id, ReadScope $scope): bool
    {
        $query = ReceivedDocument::query();
        $query->where('user_id', $scope->owner->value);
        $query->where('category_id', $id->value);

        return $query->exists();
    }

    public function create(WriteScope $scope, ReceivedDocumentCategoryWriteData $data): ReceivedDocumentCategoryDTO
    {
        $attributes = EloquentReceivedDocumentCategoryMapper::toAttributes($data);
        $attributes['user_id'] = $scope->owner->value;

        return EloquentReceivedDocumentCategoryMapper::toDTO(
            ReceivedDocumentCategory::create($attributes),
        );
    }

    public function update(
        ReceivedDocumentCategoryId $id,
        WriteScope $scope,
        ReceivedDocumentCategoryWriteData $data,
    ): ReceivedDocumentCategoryDTO {
        $query = $this->owned($scope->owner->value);
        $query->whereKey($id->value);
        $category = $query->firstOrFail();
        $category->fill(
            EloquentReceivedDocumentCategoryMapper::toAttributes($data),
        );
        $category->save();

        return EloquentReceivedDocumentCategoryMapper::toDTO($category);
    }

    public function archive(
        ReceivedDocumentCategoryId $id,
        WriteScope $scope,
        DateTimeImmutable $archived,
    ): void {
        $query = $this->owned($scope->owner->value);
        $query->whereKey($id->value);
        $query->update(['archived_at' => $archived]);
    }

    public function restore(ReceivedDocumentCategoryId $id, WriteScope $scope): void
    {
        $query = $this->owned($scope->owner->value);
        $query->whereKey($id->value);
        $query->update(['archived_at' => null]);
    }

    public function delete(ReceivedDocumentCategoryId $id, WriteScope $scope): void
    {
        $query = $this->owned($scope->owner->value);
        $query->whereKey($id->value);
        $query->delete();
    }

    /** @return Builder<ReceivedDocumentCategory> */
    private function owned(int $owner): Builder
    {
        $query = ReceivedDocumentCategory::query();
        $query->where('user_id', $owner);

        return $query;
    }
}
