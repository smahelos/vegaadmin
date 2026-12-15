<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\ValueObjects;

use App\Domain\ReceivedDocument\Exceptions\ReceiptAboveLimitException;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;

/**
 * A simplified tax document (§ 30 ZDPH, D-051, point 5): a received invoice without a due date, up to 10 000 Kč.
 */
final readonly class Receipt
{
    private const LIMIT = '10000';

    /**
     * @throws ReceiptAboveLimitException when a receipt in CZK exceeds 10 000 Kč
     */
    public function __construct(public ReceivedTaxDocument $document)
    {
        $total = $document->total;
        if ($total->currency !== Currency::CZK) {
            return;
        }
        $limit = Money::fromString(self::LIMIT, Currency::CZK);
        $excess = $total->subtract($limit);
        if ($excess->isPositive()) {
            throw new ReceiptAboveLimitException($total);
        }
    }
}
