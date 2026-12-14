<?php

declare(strict_types=1);

namespace App\Domain\ReceivedDocument\DTO;

use App\Domain\ReceivedDocument\ValueObjects\ReceivedDocumentCategoryId;
use App\Domain\User\ValueObjects\UserId;
use DateTimeImmutable;

final readonly class ReceivedDocumentCategoryDTO
{
    public function __construct(
        public ReceivedDocumentCategoryId $id,
        public UserId $owner,
        public string $name,
        public ?DateTimeImmutable $archived,
    ) {}

    public function isArchived(): bool
    {
        return $this->archived !== null;
    }
}
