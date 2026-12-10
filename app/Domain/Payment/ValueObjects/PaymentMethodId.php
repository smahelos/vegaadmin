<?php

declare(strict_types=1);

namespace App\Domain\Payment\ValueObjects;

use App\Domain\Shared\Identity\Exceptions\InvalidIdException;

final readonly class PaymentMethodId
{
    public function __construct(
        public int $value,
    ) {
        if ($value <= 0) {
            throw new InvalidIdException('payment method', $value);
        }
    }

    public static function fromInt(int $value): self
    {
        return new self($value);
    }
}
