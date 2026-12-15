<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\ValueObjects;

use App\Domain\ReceivedDocument\Exceptions\LinesDoNotMatchTotalException;
use App\Domain\Shared\Money\Exceptions\NegativeAmountException;
use App\Domain\Shared\Money\ValueObjects\Money;
use DateTimeImmutable;

/**
 * A payment without a tax document and without VAT: insurance, a fee, an instalment (D-051, point 5). Its date is
 * the day the expense belongs to.
 */
final readonly class OtherExpense
{
    /**
     * @param  list<ReceivedDocumentLine>  $lines
     *
     * @throws LinesDoNotMatchTotalException
     * @throws NegativeAmountException
     */
    public function __construct(
        public DateTimeImmutable $date,
        public Money $total,
        public array $lines,
    ) {
        if ($total->isNegative()) {
            throw new NegativeAmountException($total);
        }
        ReceivedDocumentLine::assertAddUpTo($lines, $total);
    }
}
