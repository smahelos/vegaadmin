<?php

declare(strict_types=1);

namespace App\Domain\Invoice\ValueObjects;

use DateTimeImmutable;

/**
 * The day a correction took place, stored as the tax point date of a corrective document (D-050, point 15).
 */
final readonly class CorrectionDay
{
    /** § 42 odst. 5 ZDPH: a payer delivers the corrective tax document within 15 days of the correction. */
    private const DELIVERY_DAYS = 15;

    public function __construct(
        public DateTimeImmutable $date,
    ) {}

    public function deliveryDeadline(): DateTimeImmutable
    {
        return $this->date->modify('+' . self::DELIVERY_DAYS . ' days');
    }
}
