<?php

declare(strict_types=1);

namespace App\Domain\Product\Services;

use App\Domain\Product\Contracts\ProductDtoWriteRepositoryInterface;
use App\Domain\Product\DTO\ProductDTO;
use App\Domain\Product\DTO\ProductWriteData;
use App\Domain\Product\Validation\ProductCreationValidator;
use App\Domain\Product\ValueObjects\ProductId;
use App\Domain\Shared\Authorization\ValueObjects\WriteScope;

final class ProductService
{
    public function __construct(
        private readonly ProductDtoWriteRepositoryInterface $productWriteRepository,
        private readonly ProductCreationValidator $validator,
    ) {}

    public function createProduct(WriteScope $scope, ProductWriteData $writeData): ProductDTO
    {
        $validatedData = $this->validator->validateForCreation(
            $writeData->toArray(),
            $scope->owner->value,
        );

        return $this->productWriteRepository->create(
            $scope,
            ProductWriteData::fromArray($validatedData),
        );
    }

    public function updateProduct(
        ProductId $productId,
        WriteScope $scope,
        ProductWriteData $writeData,
    ): ProductDTO {
        $validatedData = $this->validator->validateForUpdate($writeData->toArray());

        return $this->productWriteRepository->update(
            $productId,
            $scope,
            ProductWriteData::fromArray($validatedData),
        );
    }
}
