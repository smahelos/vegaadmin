<?php

declare(strict_types=1);

namespace Tests\Support\Fakes\Shared;

use App\Domain\Shared\Time\Contracts\ClockInterface;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\Config;

final class FixedClock implements ClockInterface
{
    public function __construct(
        private readonly DateTimeImmutable $now,
    ) {}

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function today(): DateTimeImmutable
    {
        $zone = new DateTimeZone(
            Config::string('app.schedule_timezone'),
        );
        $localNow = $this->now->setTimezone($zone);

        return $localNow->setTime(0, 0);
    }
}
