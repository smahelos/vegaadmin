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
