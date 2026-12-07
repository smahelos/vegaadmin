<?php

declare(strict_types=1);

namespace App\Domain\Invoice\ValueObjects;

use InvalidArgumentException;

/**
 * A signed line quantity with at most three decimals, as `issued_document_lines.quantity` stores it. Held in
 * thousandths, so the current state of an invoice adds quantities exactly.
 */
final readonly class Quantity
{
    private const SCALE = 1000;

    /** decimal(10, 3): seven digits before the point, so the thousandths always fit an int. */
    private const MAX_WHOLE_DIGITS = 7;

    private function __construct(
        public int $thousandths,
    ) {}

    /**
     * @throws InvalidArgumentException when the value is not a decimal with at most seven digits before the point and
     *                                  three after it
     */
    public static function fromString(string $value): self
    {
        if (
            !preg_match(
                '/^(-?)(\d{1,' . self::MAX_WHOLE_DIGITS . '})(?:\.(\d{1,3})0*)?$/',
                $value,
                $matches,
            )
        ) {
            throw new InvalidArgumentException('Invalid quantity: ' . $value);
        }
        $fraction = str_pad(
            $matches[3] ?? '',
            3,
            '0',
        );
        $thousandths = (int) $matches[2] * self::SCALE + (int) $fraction;

        return new self($matches[1] === '-' ? -$thousandths : $thousandths);
    }

    public function add(self $other): self
    {
        return new self($this->thousandths + $other->thousandths);
    }

    public function subtract(self $other): self
    {
        return new self($this->thousandths - $other->thousandths);
    }

    public function isNegative(): bool
    {
        return $this->thousandths < 0;
    }

    public function isZero(): bool
    {
        return $this->thousandths === 0;
    }

    /** The decimal string with three decimals, e.g. "-1.500". */
    public function decimal(): string
    {
        $magnitude = abs($this->thousandths);
        $sign = $this->thousandths < 0 ? '-' : '';

        return sprintf(
            '%s%d.%03d',
            $sign,
            intdiv($magnitude, self::SCALE),
            $magnitude % self::SCALE,
        );
    }
}
