<?php

declare(strict_types=1);

namespace App\Domain\Invoice\DTO;

use App\Domain\Invoice\ValueObjects\DocumentLineId;
use App\Domain\Product\ValueObjects\ProductId;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Unit\Enums\Unit;

/**
 * One stored line of an issued document. A line without a product is a custom item typed into the invoice.
 */
final readonly class InvoiceProductDTO
{
    /**
     * @param  string  $quantity  Decimal string, signed on a corrective document, e.g. "1.500"
     * @param  string  $taxRate  VAT rate in percent as a decimal string, e.g. "21.00"
     */
    public function __construct(
        public DocumentLineId $id,
        public ?ProductId $productId,
        public string $name,
        public string $quantity,
        public Unit $unit,
        public Money $price,
        public string $taxRate,
        public ?string $category = null,
        public ?string $description = null,
    ) {}

    /** Price times quantity, rounded half up to cents, as the line prints it; VAT is computed by rate (InvoiceTotals). */
    public function base(): Money
    {
        return $this->price->multiplyBy($this->quantity);
    }
}
