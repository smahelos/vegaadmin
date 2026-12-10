<?php

declare(strict_types=1);

namespace App\Domain\User\ValueObjects;

use App\Domain\Shared\Identity\Exceptions\InvalidIdException;

final readonly class UserId
{
    public function __construct(
        public int $value,
    ) {
        if ($value <= 0) {
            throw new InvalidIdException('user', $value);
        }
    }

    public static function fromInt(int $value): self
    {
        return new self($value);
    }
}
