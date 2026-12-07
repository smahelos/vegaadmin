<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Eloquent\Invoice\Mappers;

use App\Domain\Invoice\ValueObjects\BusinessCase;
use App\Domain\Shared\Money\Enums\Currency;
use App\Domain\Shared\Money\ValueObjects\Money;
use App\Models\IssuedDocument;

final class EloquentBusinessCaseMapper
{
    /** An invoice read with `CorrectionTotalsQuery::join()` */
    public static function toBusinessCase(IssuedDocument $invoice): BusinessCase
    {
        $currency = Currency::from($invoice->currency);
        $correctionsTotal = $invoice->getAttribute('corrections_total');

        return new BusinessCase(
            Money::fromString(
                (string) $invoice->total,
                $currency,
            ),
            Money::fromString(
                $correctionsTotal === null ? '0' : (string) $correctionsTotal,
                $currency,
            ),
            (int) $invoice->getAttribute('corrections_count'),
        );
    }
}
