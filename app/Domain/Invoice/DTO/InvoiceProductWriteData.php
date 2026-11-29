<?php

declare(strict_types=1);

namespace App\Domain\Invoice\DTO;

use App\Domain\Invoice\Exceptions\NegativeQuantityException;
use App\Domain\Product\ValueObjects\ProductId;
use App\Domain\Shared\Money\Exceptions\NegativeAmountException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Unit\Enums\Unit;

/**
 * One invoice line. A line without a product is a custom item typed into the invoice.
 */
final readonly class InvoiceProductWriteData
{
    /**
     * @param  string  $quantity  Non-negative decimal string, e.g. "1.5"
     * @param  string  $taxRate  VAT rate in percent as a decimal string, e.g. "21"
     */
    public function __construct(
        public string $name,
        public string $quantity,
        public Unit $unit,
        public Money $price,
        public string $taxRate,
        public ?ProductId $productId = null,
        public ?string $category = null,
        public ?string $description = null,
    ) {
        if ($price->isNegative()) {
            throw new NegativeAmountException($price);
        }
        if (str_starts_with($quantity, '-')) {
            throw new NegativeQuantityException($quantity);
        }
    }

    public function isCustomProduct(): bool
    {
        return $this->productId === null;
    }

    /** Price times quantity, rounded half up to cents, as the line prints it; VAT is computed by rate (InvoiceTotals). */
    public function base(): Money
    {
        return $this->price->multiplyBy($this->quantity);
    }
}
