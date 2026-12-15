<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\ValueObjects;

use App\Domain\ReceivedDocument\Exceptions\LinesDoNotMatchTotalException;
use App\Domain\Shared\Money\Exceptions\NegativeAmountException;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Domain\Shared\Tax\ValueObjects\VatLine;
use InvalidArgumentException;

/**
 * One part of the breakdown of a received document by what the money was spent on (D-051, point 4). On a document
 * with VAT the amount is a base of the rate, on any other document the amount without a rate.
 */
final readonly class ReceivedDocumentLine
{
    /**
     * @param  ?string  $rate  VAT rate in percent without trailing zeros, null on a document without VAT
     *
     * @throws NegativeAmountException
     * @throws InvalidArgumentException when the amount or the rate does not fit its column
     */
    public function __construct(
        public string $description,
        public ReceivedDocumentCategoryId $categoryId,
        public bool $smallAsset,
        public ?string $rate,
        public Money $amount,
    ) {
        if ($amount->isNegative()) {
            throw new NegativeAmountException($amount);
        }
        self::assertStorable($amount);
        if ($rate !== null && VatLine::normalizedRate($rate) !== $rate) {
            throw new InvalidArgumentException('A line rate is held without trailing zeros: ' . $rate);
        }
        // The rate column is decimal(5,2); every rate of a VAT summary is the rate of a line
        if ($rate !== null && preg_match('/^\d{1,3}(\.\d{1,2})?$/', $rate) !== 1) {
            throw new InvalidArgumentException(
                'A line rate has at most three digits and two decimal places: ' . $rate,
            );
        }
    }

    /**
     * The amount columns are decimal(18,2): an amount with more decimal places would be rounded on insert and no longer
     * add up to the summary it was checked against.
     *
     * @throws InvalidArgumentException
     */
    public static function assertStorable(Money $amount): void
    {
        if (preg_match('/\.\d{3,}$/', $amount->amount) === 1) {
            throw new InvalidArgumentException(
                'A received document amount has at most two decimal places: ' . $amount,
            );
        }
    }

    /**
     * Checks the lines of a document without VAT: at least one, none with a rate, adding up to the total.
     *
     * @param  list<self>  $lines
     *
     * @throws LinesDoNotMatchTotalException
     * @throws InvalidArgumentException when there is no line, a line has a rate or another currency
     */
    public static function assertAddUpTo(array $lines, Money $total): void
    {
        if ($lines === []) {
            throw new InvalidArgumentException('A received document has at least one line');
        }
        $sum = Money::fromString('0', $total->currency);
        foreach ($lines as $line) {
            if ($line->rate !== null) {
                throw new InvalidArgumentException('A line of a document without VAT has no rate');
            }
            $sum = $sum->add($line->amount);
        }
        if (!$sum->equals($total)) {
            throw new LinesDoNotMatchTotalException($sum, $total);
        }
    }
}
