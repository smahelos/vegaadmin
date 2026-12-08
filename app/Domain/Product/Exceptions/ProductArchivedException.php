<?php

declare(strict_types=1);

namespace App\Domain\Product\Exceptions;

use App\Domain\Product\ValueObjects\ProductId;
use DomainException;

/**
 * Thrown when a draft newly picks an archived product; a draft keeps a product that was archived after it was
 * picked.
 */
final class ProductArchivedException extends DomainException
{
    public function __construct(
        public readonly ProductId $productId,
    ) {
        parent::__construct(
            "An archived product {$productId->value} cannot be picked",
        );
    }
}
