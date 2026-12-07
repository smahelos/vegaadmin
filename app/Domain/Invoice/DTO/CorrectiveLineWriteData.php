<?php

declare(strict_types=1);

namespace App\Domain\Invoice\DTO;

use App\Domain\Invoice\ValueObjects\DocumentLineId;
use App\Domain\Invoice\ValueObjects\Quantity;
use App\Domain\Product\ValueObjects\ProductId;
use App\Domain\Shared\Money\Exceptions\NegativeAmountException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Unit\Enums\Unit;
use InvalidArgumentException;

/**
 * A difference line of a corrective document: a signed quantity and a non-negative unit price (D-050, point 14).
 */
final readonly class CorrectiveLineWriteData
{
    /**
     * @param  string  $quantity  Signed decimal string, e.g. "-1.500"
     * @param  string  $taxRate  VAT rate in percent as a decimal string, e.g. "21"
     * @param  DocumentLineId|null  $correctedLineId  Null for an added line
     *
     * @throws NegativeAmountException
     * @throws InvalidArgumentException when the quantity is zero or not a decimal
     */
    public function __construct(
        public string $name,
        public string $quantity,
        public Unit $unit,
        public Money $price,
        public string $taxRate,
        public ?DocumentLineId $correctedLineId = null,
        public ?ProductId $productId = null,
        public ?string $category = null,
        public ?string $description = null,
    ) {
        if ($price->isNegative()) {
            throw new NegativeAmountException($price);
        }
        $difference = Quantity::fromString($quantity);
        if ($difference->isZero()) {
            throw new InvalidArgumentException('A difference line changes the quantity');
        }
    }

    /** The difference of the line that changes the quantity of a line of the current state. */
    public static function changing(InvoiceProductDTO $line, Quantity $difference): self
    {
        return new self(
            name: $line->name,
            quantity: $difference->decimal(),
            unit: $line->unit,
            price: $line->price,
            taxRate: $line->taxRate,
            correctedLineId: $line->id,
            productId: $line->productId,
            category: $line->category,
            description: $line->description,
        );
    }
}
