<?php

declare(strict_types=1);

namespace App\Domain\System\ValueObjects;

use App\Domain\Shared\Identity\Exceptions\InvalidIdException;

final readonly class CronTaskId
{
    private function __construct(
        public int $value,
    ) {}

    /**
     * @throws InvalidIdException when the id is not positive
     */
    public static function fromInt(int $value): self
    {
        if ($value <= 0) {
            throw new InvalidIdException('cron task', $value);
        }

        return new self($value);
    }
}
