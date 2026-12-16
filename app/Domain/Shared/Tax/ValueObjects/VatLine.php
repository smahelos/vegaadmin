<?php

declare(strict_types=1);

namespace App\Domain\Shared\Tax\ValueObjects;

use App\Domain\Shared\Money\ValueObjects\Money;
use InvalidArgumentException;

/**
 * The tax base and VAT of one VAT rate of a document, as its summary by rate states them.
 */
final readonly class VatLine
{
    /**
     * @param  string  $rate  VAT rate in percent without trailing zeros, e.g. "21" or "10.5"
     */
    public function __construct(
        public string $rate,
        public Money $base,
        public Money $vat,
    ) {}

    /**
     * The VAT line of a receipt that states only the total of the rate (§ 37 písm. b ZDPH): the VAT is
     * total × r / (10 000 + r) with r the rate in hundredths of a percent, so the division by an integer is exact
     * before its one rounding to 2 places half up; the base is the rest. It equals total − total / (1 + rate) without
     * an intermediate rounding.
     *
     * @throws InvalidArgumentException when the rate is not a decimal with at most two decimal places
     */
    public static function fromReceiptTotal(string $rate, Money $total): self
    {
        $rate = self::normalizedRate($rate);
        $parts = explode('.', $rate);
        $fraction = $parts[1] ?? '';
        if (strlen($fraction) > 2) {
            throw new InvalidArgumentException('A receipt rate has at most two decimal places: ' . $rate);
        }

        $hundredths = (int) ($parts[0] . str_pad(
            $fraction,
            2,
            '0',
        ));
        $product = $total->multiply($hundredths);
        $vat = $product->divideRounding(10000 + $hundredths);

        return new self(
            $rate,
            $total->subtract($vat),
            $vat,
        );
    }

    public function total(): Money
    {
        return $this->base->add($this->vat);
    }

    /**
     * The rate in percent without trailing zeros, as a VAT line holds it: "21.00" and "21" are one rate.
     *
     * @throws InvalidArgumentException when the rate is not a non-negative decimal
     */
    public static function normalizedRate(string $rate): string
    {
        if (!preg_match('/^\d+(\.\d+)?$/', $rate)) {
            throw new InvalidArgumentException('Invalid VAT rate: ' . $rate);
        }
        $rate = ltrim($rate, '0');
        if (str_contains($rate, '.')) {
            $rate = rtrim($rate, '0');
            $rate = rtrim($rate, '.');
        }
        if ($rate === '' || $rate[0] === '.') {
            return '0' . $rate;
        }

        return $rate;
    }
}
