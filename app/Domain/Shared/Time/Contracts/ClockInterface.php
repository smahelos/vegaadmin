<?php

declare(strict_types=1);

namespace App\Domain\Shared\Time\Contracts;

use DateTimeImmutable;

/**
 * Keeps Domain and Application free from a datetime library and lets tests fix the time.
 */
interface ClockInterface
{
    public function now(): DateTimeImmutable;

    /**
     * Midnight of the current calendar day in Billex's local time (`app.schedule_timezone`): business dates follow
     * the Czech calendar, while stored timestamps stay in UTC.
     */
    public function today(): DateTimeImmutable;
}
