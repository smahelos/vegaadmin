<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\ValueObjects;

use App\Domain\Shared\Identity\Exceptions\InvalidIdException;

final readonly class ReceivedDocumentCategoryId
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
            throw new InvalidIdException('received document category', $value);
        }

        return new self($value);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }
}
