<?php

declare(strict_types=1);

namespace App\Domain\Subscription\ValueObjects;

use App\Domain\Shared\Identity\Exceptions\InvalidIdException;

final readonly class SubscriptionPlanId
{
    private function __construct(public int $value)
    {
        if ($value <= 0) {
            throw new InvalidIdException('subscription plan', $value);
        }
    }

    public static function fromInt(int $value): self
    {
        return new self($value);
    }
}
