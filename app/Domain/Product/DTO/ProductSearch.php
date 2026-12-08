<?php

declare(strict_types=1);

namespace App\Domain\Product\DTO;

use App\Domain\Product\Enums\ProductSort;
use App\Domain\Product\ValueObjects\ProductId;
use App\Domain\Shared\Money\Enums\Currency;

/**
 * One page of the user's active or archived products. The term matches the name or description; a currency
 * keeps only the products priced in it.
 */
final readonly class ProductSearch
{
    /**
     * @param  list<ProductId>  $excluded  products already picked, left out of the page
     */
    public function __construct(
        public ?string $term,
        public bool $archived,
        public ProductSort $sort,
        public bool $ascending,
        public array $excluded,
        public ?Currency $currency,
    ) {}
}
