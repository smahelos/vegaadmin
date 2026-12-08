<?php

declare(strict_types=1);

namespace App\Application\Product\Commands;

use App\Domain\Product\Contracts\ProductDtoReadRepositoryInterface;
use App\Domain\Product\Contracts\ProductDtoWriteRepositoryInterface;
use App\Domain\Product\Exceptions\ProductNotFoundException;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\User\Enums\LimitedEntity;
use App\Domain\User\Services\EntityLimit;

/**
 * Restoring takes a place within the capacity limit.
 */
final class RestoreProductHandler
{
    public function __construct(
        private readonly ProductDtoReadRepositoryInterface $products,
        private readonly ProductDtoWriteRepositoryInterface $productWriter,
        private readonly EntityLimit $limits,
    ) {}

    public function handle(RestoreProduct $command, WriteScope $scope): void
    {
        $product = $this->products->findById($command->id, $scope->read)
            ?? throw new ProductNotFoundException($command->id);
        if (!$product->isArchived()) {
            return;
        }

        $this->limits->assertCanCreate($command->owner, LimitedEntity::PRODUCT);
        $this->productWriter->restore($command->id, $scope);
    }
}
