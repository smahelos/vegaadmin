<?php

declare(strict_types=1);

namespace App\Domain\Product\Contracts;

use App\Domain\Product\DTO\ProductDTO;
use App\Domain\Product\DTO\ProductWriteData;
use App\Domain\Product\ValueObjects\ProductId;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;
use DateTimeImmutable;

interface ProductDtoWriteRepositoryInterface
{
    /** The owner comes from the scope, never from the data. */
    public function create(WriteScope $scope, ProductWriteData $writeData): ProductDTO;

    /** The owner stays: a product never moves to another owner. */
    public function update(
        ProductId $id,
        WriteScope $scope,
        ProductWriteData $writeData,
    ): ProductDTO;

    public function archive(
        ProductId $id,
        WriteScope $scope,
        DateTimeImmutable $archived,
    ): void;

    public function restore(ProductId $id, WriteScope $scope): void;
}
