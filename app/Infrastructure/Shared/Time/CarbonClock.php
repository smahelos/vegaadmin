<?php

declare(strict_types=1);

namespace App\Infrastructure\Shared\Time;

use App\Domain\Shared\Time\Contracts\ClockInterface;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Support\Facades\Config;

final class CarbonClock implements ClockInterface
{
    public function now(): DateTimeImmutable
    {
        return CarbonImmutable::now();
    }

    public function today(): DateTimeImmutable
    {
        return CarbonImmutable::today(
            Config::string('app.schedule_timezone'),
        );
    }
}
