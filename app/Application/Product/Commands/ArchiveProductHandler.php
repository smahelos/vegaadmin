<?php

declare(strict_types=1);

namespace App\Application\Product\Commands;

use App\Domain\Product\Contracts\ProductDtoReadRepositoryInterface;
use App\Domain\Product\Contracts\ProductDtoWriteRepositoryInterface;
use App\Domain\Product\Exceptions\ProductNotFoundException;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use App\Domain\Shared\Time\Contracts\ClockInterface;

/**
 * Archiving frees a place within the capacity limit.
 */
final class ArchiveProductHandler
{
    public function __construct(
        private readonly ProductDtoReadRepositoryInterface $products,
        private readonly ProductDtoWriteRepositoryInterface $productWriter,
        private readonly ClockInterface $clock,
    ) {}

    public function handle(ArchiveProduct $command, WriteScope $scope): void
    {
        $product = $this->products->findById($command->id, $scope->read)
            ?? throw new ProductNotFoundException($command->id);
        if ($product->isArchived()) {
            return;
        }

        $this->productWriter->archive(
            $command->id,
            $scope,
            $this->clock->now(),
        );
    }
}
