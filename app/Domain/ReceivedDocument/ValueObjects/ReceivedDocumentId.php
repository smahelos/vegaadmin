<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\ValueObjects;

use App\Domain\Shared\Identity\Exceptions\InvalidIdException;

final readonly class ReceivedDocumentId
{
    private function __construct(public int $value)
    {
        if ($value <= 0) {
            throw new InvalidIdException('received document', $value);
        }
    }

    public static function fromInt(int $value): self
    {
        return new self($value);
    }
}
