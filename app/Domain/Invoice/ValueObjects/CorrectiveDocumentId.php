<?php

declare(strict_types=1);

namespace App\Domain\Invoice\ValueObjects;

use App\Domain\Shared\Identity\Exceptions\InvalidIdException;

final readonly class CorrectiveDocumentId
{
    public function __construct(
        public int $value,
    ) {
        if ($value <= 0) {
            throw new InvalidIdException('corrective document', $value);
        }
    }

    public static function fromInt(int $value): self
    {
        return new self($value);
    }
}
